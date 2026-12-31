export type PurchaseOrderStatus = 'draft' | 'confirmed' | 'completed' | 'cancelled';

const styles: Record<PurchaseOrderStatus, string> = {
    draft: 'bg-amber-100 text-amber-800',
    confirmed: 'bg-sky-100 text-sky-800',
    completed: 'bg-emerald-100 text-emerald-800',
    cancelled: 'bg-red-100 text-red-800',
};

export default function StatusBadge({ status }: { status: PurchaseOrderStatus }) {
    return (
        <span className={`rounded-full px-2 py-0.5 text-xs font-semibold capitalize ${styles[status] ?? 'bg-neutral-100 text-neutral-800'}`}>
            {status}
        </span>
    );
}

/** Format an ISO date (YYYY-MM-DD) as e.g. 26 Dec 2026, timezone-safe. */
export function formatOrderDate(value: string | null): string {
    if (!value) return '—';
    const date = new Date(`${value.slice(0, 10)}T00:00:00`);
    return Number.isNaN(date.getTime()) ? value : date.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });
}
