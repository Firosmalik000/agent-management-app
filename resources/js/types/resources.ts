export type ResourceKind = 'providers' | 'accounts' | 'models';

export interface Provider {
    id: string;
    name: string;
    family: string;
    enabled: boolean;
    registry_key: string | null;
    auth_methods: string[];
    contract: string;
    connection: string;
    support: string;
}

export interface RateLimitBucket {
    used_percent: number | null;
    remaining_percent: number | null;
    window_mins: number | null;
    resets_at: string | null;
}

export interface UsageSnapshot {
    status?: string;
    plan_type?: string | null;
    ordinary_usage_allowed?: boolean | null;
    rate_limit_reached_type?: string | null;
    availability?: string;
    primary?: RateLimitBucket | null;
    secondary?: RateLimitBucket | null;
}

export interface Account {
    id: string;
    label: string;
    provider_id: string;
    provider_name: string;
    provider_family?: string;
    auth_method: string;
    enabled: boolean;
    authentication: string;
    connection: string;
    external_ref?: string | null;
    email?: string | null;
    plan_type?: string | null;
    auth_status?: string;
    availability?: string;
    is_default?: boolean;
    usage_snapshot?: UsageSnapshot | null;
    last_synced_at?: string | null;
}

export interface RegisteredModel {
    id: string;
    name: string;
    model_key: string;
    provider_id: string;
    provider_name: string;
    family: string;
    enabled: boolean;
    provider_enabled: boolean;
    capability_list: string[];
    reasoning_effort_list?: string[];
    default_reasoning_effort?: string | null;
    account_id?: string | null;
    execution_surface?: string;
    favorite?: boolean;
    context_budget: number;
    selectable: boolean;
    adapter_supported: boolean;
    availability: string;
    auth_status: string;
    origin: string;
    is_default: boolean;
}

export interface Combo {
    id: string;
    name: string;
    template_key: string;
    description: string | null;
    strategy: string;
    primary_model_id: string | null;
    fallback_model_ids: string[];
    account_id: string | null;
    reasoning_mode: string;
    reasoning_effort: string | null;
    required_capabilities: string[];
    cost_policy: string;
    context_budget: number;
    enabled: boolean;
}

export interface ResourcePageProps {
    kind: ResourceKind;
    providers: Provider[];
    accounts: Account[];
    models: RegisteredModel[];
    catalog: Record<string, { label: string; auth_methods: string[]; contract: string }>;
    poolSchemaReady?: boolean;
}
