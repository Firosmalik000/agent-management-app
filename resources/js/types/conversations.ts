import type { Combo, RegisteredModel } from './resources';
export interface Conversation {
    id: string;
    title: string;
    model_id: string | null;
    combo_id?: string | null;
    reasoning_effort?: string | null;
    archived_at: string | null;
    project_id: string | null;
    intelligence_mode: string;
    autonomy_mode: string;
    execution_device_id: string | null;
    updated_at: string;
}

export interface PageSlice<T> {
    data: T[];
    current_page: number;
    next_page_url: string | null;
    prev_page_url: string | null;
}

export interface ConversationNavigation {
    conversations: PageSlice<Conversation>;
    search: string;
    archived: boolean;
}

export interface Message {
    id: string;
    sequence: number;
    role: 'user' | 'assistant';
    content: string | null;
    task_id: string;
    attempt_id: string | null;
    status: 'pending' | 'claimed' | 'running' | 'succeeded' | 'failed' | 'interrupted' | 'unknown' | 'cancelled';
    created_at: string;
    partial_text: string | null;
    cancel_requested_at: string | null;
    cancel_acknowledged_at: string | null;
}

export interface ChatWorkspaceProps {
    conversation: Conversation | null;
    messages: PageSlice<Message> | null;
    workspaceNavigation: ConversationNavigation;
    files: {id:string;name:string;mime:string;bytes:number;kind:string}[];
    projects: { id: string; name: string }[];
    messageLimits: { characters: number; bytes: number; contextBytes: number; envelopeBytes: number };
    registeredModels: RegisteredModel[];
    registeredCombos?: Combo[];
    submissionKey: string;
    unsettled: boolean;
    activity: { kind: string; created_at: string; task_id: string }[];
    checkpoints: { summary: string; created_at: string }[];
    devices: DeviceStatus[];
}

export interface DeviceStatus {
 id: string;
 name: string;
 last_seen_at: string | null;
 expires_at: string;
 revoked_at: string | null;
 availability: 'revoked' | 'expired' | 'recent_heartbeat' | 'offline_or_not_started';
 connector_mode: string;
 execution_permission: string;
 hermes: string;
 provider: string;
 reported_at: string | null;
}
