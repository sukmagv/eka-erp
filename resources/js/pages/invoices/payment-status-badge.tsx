export type PaymentStatus = 'unpaid' | 'partial' | 'paid';

const styles: Record<PaymentStatus, string> = {
    unpaid: 'bg-red-100 text-red-800',
    partial: 'bg-amber-100 text-amber-800',
    paid: 'bg-emerald-100 text-emerald-800',
};

export default function PaymentStatusBadge({ status, overdue = false }: { status: PaymentStatus; overdue?: boolean }) {
    return (
        <span className="inline-flex items-center gap-1">
            <span className={`rounded-full px-2 py-0.5 text-xs font-semibold capitalize ${styles[status] ?? 'bg-neutral-100 text-neutral-800'}`}>
                {status}
            </span>
            {overdue && <span className="rounded-full bg-red-600 px-2 py-0.5 text-xs font-semibold text-white">Overdue</span>}
        </span>
    );
}
