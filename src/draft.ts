import { useQueryClient } from '@tanstack/react-query';
import { useMemo, useRef, useState } from 'react';
import { fetchOverview, GAMES, save, status, type Changes, type Overview } from './api';
import { bookOf, gamesOf, versionOf } from './logic';
import { lookOf } from './looks';
import { merge, same } from './merge';

type Draft = Record<string, unknown>;
export interface Clash {
    /** The books both changed, and in each what. */
    paths: string[][];
    fresh: Overview;
}

/** A document with everything in it that may be missing in the stored one, so that two of them can be compared. */
export const whole = (data: Overview, name: string): unknown => (name === GAMES ? { games: gamesOf(data) } : name.startsWith('@look') ? lookOf(data, name) : bookOf(data, name));

/**
 * What was changed on the page and is not saved yet, one step after the other. `view` is the panel as it would be after saving: everything on the
 * page and the preview is drawn from it.
 */
export function useDraft(data: Overview | undefined, language: string, onSaved: (versions: Record<string, number>) => unknown) {
    const client = useQueryClient();
    const [steps, setSteps] = useState<Draft[]>([{}]);
    const [clash, setClash] = useState<Clash | null>(null);
    // Each document as it was when its first change was made.
    const bases = useRef<Record<string, { version: number; data: unknown }>>({});
    const draft = steps[steps.length - 1]!;
    const names = Object.keys(draft);

    const view = useMemo((): Overview | undefined => {
        if (!data || !names.length) return data;
        const books = { ...data.books };
        for (const name of names) books[name] = { version: versionOf(data, name), previous: books[name]?.previous ?? false, data: draft[name] as Overview['books'][string]['data'] };
        const games = draft[GAMES] ? (draft[GAMES] as { games: Record<string, string> }).games : null;
        return { ...data, books, eggs: games ? data.eggs.map((egg) => ({ ...egg, game: games[egg.id] ?? egg.detected })) : data.eggs };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [data, draft]);

    const put = (changes: Draft) => {
        if (!data) return;
        const now = { ...draft };
        for (const [name, content] of Object.entries(changes)) {
            // A new start after everything of it was taken back.
            if (!steps.some((step) => name in step)) bases.current[name] = { version: versionOf(data, name), data: whole(data, name) };
            if (same(content, bases.current[name]!.data)) delete now[name];
            else now[name] = content;
        }
        if (!same(now, draft)) setSteps([...steps.slice(-60), now]);
    };
    const clear = () => {
        bases.current = {};
        setSteps([{}]);
        setClash(null);
    };

    const write = async (books: Changes) => {
        await done(await save(books));
    };
    /** The page keeps showing what was saved until the panel's own answer is there; what was changed meanwhile stays a change. */
    const done = async (versions: Record<string, number>) => {
        setClash(null);
        await onSaved(versions);
        setSteps((now) => {
            const last = now[now.length - 1]!;
            const rest = Object.fromEntries(Object.entries(last).filter(([name, content]) => !(name in draft) || !same(content, draft[name])));
            const was = bases.current;
            // The version of before: saving is then refused once and put together with what is there.
            bases.current = Object.fromEntries(Object.keys(rest).map((name) => [name, name in draft ? { version: was[name]!.version, data: draft[name] } : was[name]!]));
            return [{}, ...(Object.keys(rest).length ? [rest] : [])];
        });
    };
    /** Somebody else's changes to other things are taken along; where both changed the same, the person decides. */
    const together = async (fresh: Overview, mineWins: boolean | null) => {
        const books: Changes = {};
        const paths: string[][] = [];
        for (const name of names) {
            const base = bases.current[name]!.data;
            const theirs = whole(fresh, name);
            const { value, clashes } = mineWins === false ? merge(base, theirs, draft[name]) : merge(base, draft[name], theirs);
            paths.push(...clashes.map((path) => [name, ...path]));
            if (!same(value, theirs)) books[name] = { version: versionOf(fresh, name), data: value };
        }
        if (paths.length && mineWins === null) return setClash({ paths, fresh });
        if (Object.keys(books).length) return write(books);
        await done({});
    };
    const send = async () => {
        try {
            await write(Object.fromEntries(names.map((name) => [name, { version: bases.current[name]!.version, data: draft[name] }])));
        } catch (error) {
            if (status(error) !== 409) throw error;
            await together(await fetchOverview(client, language), null);
        }
    };
    return { view, dirty: names.length > 0, put, send, clear, clash, forget: () => setClash(null), settle: (mineWins: boolean) => together(clash!.fresh, mineWins), back: steps.length > 1 ? () => setSteps(steps.slice(0, -1)) : null };
}
