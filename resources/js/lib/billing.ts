// Shared bits of the billing pages (ADR-0010).

export type BillingStatus =
    | 'pending'
    | 'open'
    | 'closed'
    | 'invoiced'
    | 'excluded';

export type TrainingStatus =
    | 'enrolled'
    | 'started'
    | 'completed'
    | 'unenrolled';

/** Net forints, except `vat` and `gross`. */
export type Totals = {
    participants: number;
    learners: number;
    pending: number;
    unpriced: number;
    list: number;
    discount: number;
    net: number;
    vat: number;
    gross: number;
    open: number;
    closed: number;
    invoiced: number;
};

export type CourseRow = {
    course: string;
    participants: number;
    training: { status: TrainingStatus; label: string; count: number }[];
    list_price: number | null;
    discount_percent: number | null;
    unit_price: number | null;
    billable: boolean;
    list: number;
    discount: number;
    net: number;
    vat: number;
    gross: number;
    status: BillingStatus;
    status_label: string;
};

export type CompanyRow = {
    id: number | null;
    name: string;
    distributor: string;
    learners: number;
    rows: CourseRow[];
    totals: Totals;
};

export type Filters = {
    distributor: number | null;
    company: number | null;
    course: number | null;
    from: string | null;
    to: string | null;
    status: BillingStatus | null;
};

export type FilterOptions = {
    distributors: { id: number; name: string }[];
    companies: { id: number; name: string }[];
    courses: { id: number; title: string }[];
    statuses: { value: BillingStatus; label: string }[];
};

export type Paginated<T> = {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    from: number | null;
    to: number | null;
    total: number;
};

/** The filters as query parameters, without the empty ones. */
export function filterQuery(filters: Filters): Record<string, string | number> {
    return Object.fromEntries(
        Object.entries(filters).filter(
            (entry): entry is [string, string | number] =>
                entry[1] !== null && entry[1] !== '',
        ),
    );
}

// Grouping from four digits on, as in 1 200 Ft (the hu locale starts at five).
const integer = new Intl.NumberFormat('hu-HU', {
    maximumFractionDigits: 0,
    useGrouping: 'always',
} as Intl.NumberFormatOptions);
const decimal = new Intl.NumberFormat('hu-HU', { maximumFractionDigits: 2 });

export function formatForint(value: number | null): string {
    return value === null ? '–' : `${integer.format(value)}\u00a0Ft`;
}

export function formatPercent(value: number | null): string {
    return value === null ? '–' : `${decimal.format(value)}\u00a0%`;
}

/** The same rounding as App\Services\Billing\Price. */
export function discountedPrice(price: number, percent: number): number {
    return Math.round((price * (10000 - Math.round(percent * 100))) / 10000);
}

/** The first validation error, for forms that show one message. */
export function firstError(errors: Record<string, string>): string | null {
    return Object.values(errors)[0] ?? null;
}
