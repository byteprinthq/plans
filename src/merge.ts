type Tree = Record<string, unknown>;
const tree = (value: unknown): value is Tree => typeof value === 'object' && value !== null && !Array.isArray(value);
/** Equal whatever the order of the keys. */
export const same = (a: unknown, b: unknown): boolean => {
    if (tree(a) && tree(b)) return [...new Set([...Object.keys(a), ...Object.keys(b)])].every((key) => same(a[key], b[key]));
    if (Array.isArray(a) && Array.isArray(b)) return a.length === b.length && a.every((one, n) => same(one, b[n]));
    return a === b;
};

/**
 * What I changed, put on what somebody else saved in the meantime. Two people who changed different things both keep theirs.
 * `clashes` names what both changed; there `mine` is taken, and the person is asked first.
 */
export function merge(base: unknown, mine: unknown, theirs: unknown, path: string[] = []): { value: unknown; clashes: string[][] } {
    if (same(mine, theirs) || same(base, theirs)) return { value: mine, clashes: [] };
    if (same(base, mine)) return { value: theirs, clashes: [] };
    // Nothing is an empty tree: the first entry of somebody and mine go together.
    if (!(tree(mine) && tree(theirs) && (tree(base) || base === undefined))) return { value: mine, clashes: [path] };
    const value: Tree = {};
    const clashes: string[][] = [];
    for (const key of new Set([...Object.keys(theirs), ...Object.keys(mine)])) {
        const one = merge((base as Tree | undefined)?.[key], mine[key], theirs[key], [...path, key]);
        if (one.value !== undefined) value[key] = one.value;
        clashes.push(...one.clashes);
    }
    return { value, clashes };
}
