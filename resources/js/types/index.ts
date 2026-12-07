export interface AuthUser {
    id: number;
    name: string;
    email: string;
    email_verified_at: string | null;
    two_factor_enabled: boolean;
}

export interface FlashMessages {
    status: string | null;
    success: string | null;
    error: string | null;
}

export type SharedProps<T extends Record<string, unknown> = Record<string, unknown>> = T & {
    name: string;
    auth: {
        user: AuthUser | null;
    };
    flash: FlashMessages;
};
