export type UserRole =
    | 'learner'
    | 'company_admin'
    | 'distributor_admin'
    | 'superadmin';

export type GeneratedPassword = {
    name: string;
    email: string;
    password: string;
};

export type User = {
    id: number;
    name: string;
    email: string;
    role: UserRole;
    distributor_id: number | null;
    company_id: number | null;
    avatar?: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type Auth = {
    user: User;
    usesPassword: boolean;
};

export type LoginMethod = 'password' | 'microsoft' | 'google';

/** The login address of the current page (ADR-0006). */
export type Portal = {
    type: 'root' | 'admin' | 'partner' | 'company';
    name: string | null;
    loginMethod: LoginMethod | null;
};
