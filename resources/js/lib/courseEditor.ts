// Shared bits of the course editor (ADR-0009).

export type QuestionType =
    | 'true_false'
    | 'write'
    | 'select_one'
    | 'select_multiple'
    | 'pair';

export type EditableOption = {
    id: number | null;
    label: string;
    match: string | null;
    is_correct: boolean;
};

export type EditableQuestion = {
    id: number;
    type: QuestionType;
    prompt: string;
    points: number;
    correct_answer: string | null;
    options: EditableOption[];
};

export const questionTypeLabels: Record<QuestionType, string> = {
    true_false: 'Igaz / hamis',
    write: 'Szöveges válasz',
    select_one: 'Egy helyes válasz',
    select_multiple: 'Több helyes válasz',
    pair: 'Párosítás',
};

export const questionTypeHints: Record<QuestionType, string> = {
    true_false: 'A tanuló eldönti, hogy az állítás igaz vagy hamis.',
    write: 'A tanuló beírja a választ. A kis- és nagybetű nem számít, de minden más igen.',
    select_one: 'A tanuló a felsorolt lehetőségek közül egyet választ.',
    select_multiple:
        'A tanuló több lehetőséget is választhat. Csak a pontosan eltalált válasz helyes.',
    pair: 'A tanuló minden bal oldali elemhez kiválasztja a párját. Csak a hibátlan párosítás helyes.',
};

export function usesOptions(type: QuestionType): boolean {
    return (
        type === 'select_one' || type === 'select_multiple' || type === 'pair'
    );
}

/** The ids with the item at `index` moved by `delta` places. */
export function moveId(ids: number[], index: number, delta: -1 | 1): number[] {
    const target = index + delta;

    if (target < 0 || target >= ids.length) {
        return ids;
    }

    const next = [...ids];
    [next[index], next[target]] = [next[target], next[index]];

    return next;
}
