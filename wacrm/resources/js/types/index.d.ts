export interface User {
    id: string;
    full_name: string;
    email: string;
    avatar_url?: string | null;
    account_id?: string | null;
    account_role?: string | null;
    email_verified_at?: string;
}

export type PageProps<
    T extends Record<string, unknown> = Record<string, unknown>,
> = T & {
    auth: {
        user: User;
    };
};
