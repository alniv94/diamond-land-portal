export interface Owner { id:number; display_name:string; owner_type:string; email:string; contact_number:string; address:string; credit_balance:string; updated_at:string; gender?:string; }
export interface Shared { [key:string]: unknown; owner:Owner|null; brand:{primary:string;secondary:string}; status?:string; unread_count:number; realtime:{key:string|null;cluster:string}; }
export interface Choice { id:number; name:string; }
export interface Page<T> { data:T[]; current_page:number; last_page:number; prev_page_url:string|null; next_page_url:string|null; total:number; }
export interface Unit { id:number; name:string; tower:string; property:string; floor:string; classification:string; area_size:string; occupancy_status:string; ownership_percentage:string; is_primary:boolean; }
export interface Billing { id:number; unit_id:number; billing_number:string; unit:string; period:string; due_date:string; total_amount:string; paid_amount:string; adjusted_amount:string; balance_amount:string; status:string; overdue:boolean; }
export interface Ticket { id:number; subject:string; description:string; unit_id:number; unit:string; category:string; service:string; status:string; priority:string; assigned_to:string; scheduling_status:string; scheduled_at:string|null; closed_at:string|null; created_at:string; updated_at:string; can_reply:boolean; }
export interface Upload { id:number; file_name:string; download_url:string; }
export interface Payment { id:number; reference_number:string; official_receipt_no:string; payment_method:string; amount:string; unit:string; date:string; allocations:{billing_id:number;billing_number:string;paid_amount:string}[]; }
export interface Component { label:string; total_amount:string; paid_amount:string; balance_amount:string; }
export interface Snapshot { unit:Choice; from:string; to:string; as_of:string; opening_balance:string; charges:string; payments:string; adjustments:string; closing_balance:string; reconciled:boolean; billings:Page<Billing>; }
