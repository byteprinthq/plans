import { http } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';

export const address = '/api/admin/extensions/plans';
export const GAMES = '@games';

export type Mode = 'auto' | 'open' | 'closed';
export type Value = number | string[] | boolean;
export type Limit =
    | { type: 'number'; min: number; max: number; default: number; unit: string; none: number | null }
    | { type: 'choices'; of: string[]; default: string[] }
    | { type: 'switch'; default: boolean };
export interface Extension {
    id: string;
    name: string;
    declares: boolean;
    games: 'all' | string[];
    closing: string | null;
    limits: Record<string, Limit>;
    words: Record<string, string>;
}
export interface Egg {
    id: number;
    name: string;
    game: string;
    detected: string;
    servers: number;
}
export interface Level {
    mode: Mode;
    limits: Record<string, Value>;
}
export interface Plan extends Level {
    id: string;
    name: string;
    eggs: number[];
}
export interface Book {
    plans: Plan[];
    rest: Level;
    servers: Record<string, Level>;
}
export interface Stored<T = Book> {
    version: number;
    data: T;
    previous: boolean;
}
export interface Named {
    id: number;
    name: string;
    egg: number;
    owner: string | null;
}
export interface Overview {
    extensions: Extension[];
    eggs: Egg[];
    games: string[];
    books: Record<string, Stored<Partial<Book> & { games?: Record<string, string> }>>;
    servers: Record<string, Named>;
}
export type Changes = Record<string, { version: number; data: unknown }>;

/** The panel's own sentence; `offline` when there was no answer at all. */
export const why = (error: unknown, offline: string): string => {
    const { response, message } = error as { response?: { data?: { errors?: { detail?: string }[] } }; message: string };
    return response ? (response.data?.errors?.[0]?.detail ?? message) : offline;
};
export const status = (error: unknown): number | undefined => (error as { response?: { status?: number } }).response?.status;

const key = ['ext', 'plans', 'overview'];

export const useOverview = (language: string) =>
    useQuery({
        queryKey: [...key, language],
        queryFn: async () => (await http.get<Overview>(address, { params: { lang: language } })).data,
        // What is typed stays until it is saved; a fresh copy only when asked for.
        refetchOnWindowFocus: false,
    });

export function useReload() {
    const client = useQueryClient();
    return () => client.invalidateQueries({ queryKey: key });
}

/** Saves all or none, and answers the versions that would undo it. */
export async function save(books: Changes): Promise<Record<string, number>> {
    const { data } = await http.put<{ books: Record<string, Stored> }>(`${address}/books`, { books });
    return Object.fromEntries(Object.entries(data.books).map(([name, book]) => [name, book.version]));
}
