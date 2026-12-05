export type Option = { value: string; label: string };

export type RequestRow = {
    id: number;
    request_number: string;
    source: string;
    status: string;
    status_label: string;
    hospital: string | null;
    urgency: string;
    urgency_label: string;
    priority: string | null;
    patient: string | null;
    needed_at: string | null;
    created_at: string | null;
    summary: string;
    progress: { dispatched: number; quantity: number };
};

export type RequestDetail = RequestRow & {
    hospital_id: number | null;
    hospital_name: string | null;
    patient_reference: string | null;
    patient_initials: string | null;
    patient_gender: string | null;
    patient_blood_group: string | null;
    ward: string | null;
    indication: string | null;
    requester_name: string;
    requester_relation: string | null;
    requester_phone: string | null;
    notes: string | null;
    source_label: string;
    priority_label: string | null;
    closing_reason: string | null;
    attachments: Array<{ id: number; name: string; size: number }>;
};

export type AllocationRow = {
    id: number;
    item_id: number;
    component_id: number;
    component_number: string;
    blood_group: string;
    expires_at: string;
    status: 'reserved' | 'dispatched' | 'cancelled';
    compatibility: string | null;
    compatibility_method: string | null;
    group_override_reason: string | null;
    fefo_override_reason: string | null;
    reserved_by: string | null;
    reserved_at: string;
    dispatch_number: string | null;
    hospital_status: string | null;
    hospital_status_label: string | null;
    hospital_status_at: string | null;
    hospital_status_by: string | null;
    hospital_status_reason: string | null;
    has_hospital_evidence: boolean;
    return_received_at: string | null;
    cancelled_reason: string | null;
    next_statuses: string[];
};

export type TimelineEvent = {
    id: number;
    event: string;
    from: string | null;
    to: string | null;
    note: string | null;
    user: string | null;
    actor_label: string | null;
    created_at: string | null;
};

export type DispatchRow = {
    id: number;
    dispatch_number: string;
    dispatched_at: string;
    received_by_name: string | null;
    dispatcher?: string | null;
    has_evidence: boolean;
};

export type RequestOptions = {
    hospitals: Array<{ id: number; name: string }>;
    components: Array<{ id: number; code: string; name: string }>;
    abo: string[];
    rh: Option[];
    urgencies: Option[];
    sources: Option[];
    statuses: Option[];
};
