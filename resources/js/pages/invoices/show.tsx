import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatRupiah } from '@/lib/format';
import { type SharedData } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { FormEvent } from 'react';
import { formatOrderDate } from '../sales-orders/status-badge';
import PaymentStatusBadge, { type PaymentStatus } from './payment-status-badge';

interface Props {
    invoice: {
        id: number;
        code: string;
        total: string;
        due_date: string | null;
        created_at: string | null;
        amount_paid: number;
        amount_remaining: number;
        payment_status: PaymentStatus;
        is_overdue: boolean;
        sales_order: {
            id: number;
            code: string;
            status: string;
            customer: { id: number; name: string; email: string | null; phone: string | null } | null;
            items: {
                id: number;
                quantity: number;
                unit_price: string;
                product: { id: number; sku: string; name: string } | null;
            }[];
        } | null;
        payments: {
            id: number;
            amount: string;
            method: string;
            note: string | null;
            paid_at: string | null;
        }[];
    };
    methods: string[];
    canWrite: boolean;
}

export default function InvoiceShow({ invoice, methods, canWrite }: Props) {
    const { flash } = usePage<SharedData>().props;
    const today = new Date().toISOString().slice(0, 10);
    const { data, setData, post, processing, errors, reset } = useForm({
        amount: '',
        paid_at: today,
        method: methods[0] ?? 'transfer',
        note: '',
    });

    const recordPayment = (e: FormEvent) => {
        e.preventDefault();
        post(`/invoices/${invoice.id}/payments`, {
            preserveScroll: true,
            onSuccess: () => reset('amount', 'note'),
        });
    };

    const isPaid = invoice.payment_status === 'paid';

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Invoices', href: '/invoices' },
                { title: invoice.code, href: `/invoices/${invoice.id}` },
            ]}
        >
            <Head title={`${invoice.code} — Invoice`} />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div>
                    <Link href="/invoices" className="text-muted-foreground inline-flex items-center gap-1 text-sm hover:underline">
                        <ArrowLeft className="size-4" /> Back to invoices
                    </Link>
                    <h1 className="mt-1 flex flex-wrap items-center gap-2 text-2xl font-bold tracking-tight">
                        <span className="font-mono">{invoice.code}</span>
                        <PaymentStatusBadge status={invoice.payment_status} overdue={invoice.is_overdue} />
                    </h1>
                    <p className="text-muted-foreground text-sm">
                        {invoice.sales_order?.customer?.name ?? 'No customer'}
                        {invoice.sales_order && (
                            <>
                                {' · From '}
                                <Link href={`/sales-orders/${invoice.sales_order.id}`} className="font-mono hover:text-emerald-700 hover:underline">
                                    {invoice.sales_order.code}
                                </Link>
                            </>
                        )}
                        {' · Issued '}
                        {formatOrderDate(invoice.created_at)}
                        {' · Due '}
                        <span className={invoice.is_overdue ? 'font-semibold text-red-700' : ''}>{formatOrderDate(invoice.due_date)}</span>
                    </p>
                </div>

                {flash.success && (
                    <div className="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">{flash.success}</div>
                )}
                {flash.error && <div className="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900">{flash.error}</div>}
                {invoice.is_overdue && (
                    <div className="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900">
                        This invoice is <strong>overdue</strong> — {formatRupiah(invoice.amount_remaining)} was due on {formatOrderDate(invoice.due_date)}.
                    </div>
                )}
                {isPaid && (
                    <div className="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">
                        Paid in full. No further payment can be recorded on this invoice.
                    </div>
                )}

                <div className="grid gap-3 sm:grid-cols-3">
                    <div className="rounded-xl border bg-white p-4 shadow-sm dark:bg-neutral-900">
                        <p className="text-muted-foreground text-xs font-semibold tracking-wide uppercase">Invoice total</p>
                        <p className="mt-1 text-xl font-bold">{formatRupiah(invoice.total)}</p>
                    </div>
                    <div className="rounded-xl border bg-white p-4 shadow-sm dark:bg-neutral-900">
                        <p className="text-muted-foreground text-xs font-semibold tracking-wide uppercase">Paid</p>
                        <p className="mt-1 text-xl font-bold text-emerald-700">{formatRupiah(invoice.amount_paid)}</p>
                    </div>
                    <div className="rounded-xl border bg-white p-4 shadow-sm dark:bg-neutral-900">
                        <p className="text-muted-foreground text-xs font-semibold tracking-wide uppercase">Remaining</p>
                        <p className={`mt-1 text-xl font-bold ${invoice.amount_remaining > 0 ? 'text-amber-700' : ''}`}>
                            {formatRupiah(invoice.amount_remaining)}
                        </p>
                    </div>
                </div>

                <div className="overflow-x-auto rounded-xl border bg-white shadow-sm dark:bg-neutral-900">
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="border-b bg-neutral-50 text-left dark:bg-neutral-800">
                                <th className="px-4 py-3 font-semibold">SKU</th>
                                <th className="px-4 py-3 font-semibold">Product</th>
                                <th className="px-4 py-3 text-right font-semibold">Qty</th>
                                <th className="px-4 py-3 text-right font-semibold">Unit price</th>
                                <th className="px-4 py-3 text-right font-semibold">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {(invoice.sales_order?.items ?? []).map((item) => (
                                <tr key={item.id}>
                                    <td className="px-4 py-3 font-mono text-xs">{item.product?.sku ?? '—'}</td>
                                    <td className="px-4 py-3 font-medium">{item.product?.name ?? 'Deleted product'}</td>
                                    <td className="px-4 py-3 text-right">{item.quantity}</td>
                                    <td className="px-4 py-3 text-right">{formatRupiah(item.unit_price)}</td>
                                    <td className="px-4 py-3 text-right font-semibold">{formatRupiah(item.quantity * Number(item.unit_price))}</td>
                                </tr>
                            ))}
                        </tbody>
                        <tfoot>
                            <tr className="border-t bg-neutral-50 dark:bg-neutral-800">
                                <td colSpan={4} className="px-4 py-3 text-right font-semibold">
                                    Total
                                </td>
                                <td className="px-4 py-3 text-right font-bold">{formatRupiah(invoice.total)}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <div className="grid items-start gap-4 lg:grid-cols-2">
                    <div className="overflow-x-auto rounded-xl border bg-white shadow-sm dark:bg-neutral-900">
                        <h2 className="border-b px-4 py-3 text-sm font-semibold">Payment history</h2>
                        <table className="w-full text-sm">
                            <thead>
                                <tr className="border-b bg-neutral-50 text-left dark:bg-neutral-800">
                                    <th className="px-4 py-3 font-semibold">Date</th>
                                    <th className="px-4 py-3 font-semibold">Method</th>
                                    <th className="px-4 py-3 font-semibold">Note</th>
                                    <th className="px-4 py-3 text-right font-semibold">Amount</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {invoice.payments.map((payment) => (
                                    <tr key={payment.id}>
                                        <td className="px-4 py-3">{formatOrderDate(payment.paid_at)}</td>
                                        <td className="px-4 py-3 capitalize">{payment.method}</td>
                                        <td className="text-muted-foreground px-4 py-3">{payment.note ?? '—'}</td>
                                        <td className="px-4 py-3 text-right font-semibold text-emerald-700">{formatRupiah(payment.amount)}</td>
                                    </tr>
                                ))}
                                {invoice.payments.length === 0 && (
                                    <tr>
                                        <td colSpan={4} className="text-muted-foreground px-4 py-8 text-center">
                                            No payments yet — this invoice is unpaid.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>

                    {canWrite && !isPaid && (
                        <form onSubmit={recordPayment} className="rounded-xl border bg-white p-4 shadow-sm dark:bg-neutral-900">
                            <h2 className="text-sm font-semibold">Record payment</h2>
                            <p className="text-muted-foreground mt-1 text-sm">
                                Remaining balance: <strong>{formatRupiah(invoice.amount_remaining)}</strong>. Paying more than that is refused.
                            </p>
                            <div className="mt-4 grid gap-4 sm:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label htmlFor="amount">Amount (Rp)</Label>
                                    <Input
                                        id="amount"
                                        type="number"
                                        min="1"
                                        step="any"
                                        value={data.amount}
                                        onChange={(e) => setData('amount', e.target.value)}
                                        placeholder={String(invoice.amount_remaining)}
                                    />
                                    <InputError message={errors.amount} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="paid_at">Payment date</Label>
                                    <Input id="paid_at" type="date" value={data.paid_at} onChange={(e) => setData('paid_at', e.target.value)} />
                                    <InputError message={errors.paid_at} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="method">Method</Label>
                                    <select
                                        id="method"
                                        value={data.method}
                                        onChange={(e) => setData('method', e.target.value)}
                                        className="border-input bg-background h-9 rounded-md border px-3 text-sm capitalize"
                                    >
                                        {methods.map((m) => (
                                            <option key={m} value={m}>
                                                {m}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError message={errors.method} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="note">Note / reference (optional)</Label>
                                    <Input
                                        id="note"
                                        value={data.note}
                                        onChange={(e) => setData('note', e.target.value)}
                                        placeholder="e.g. BCA transfer ref"
                                    />
                                    <InputError message={errors.note} />
                                </div>
                            </div>
                            <Button type="submit" className="mt-4" disabled={processing}>
                                Record payment
                            </Button>
                        </form>
                    )}
                    {!canWrite && (
                        <div className="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                            You are signed in as <strong>viewer</strong> (read-only). Recording payments is disabled and blocked server-side.
                        </div>
                    )}
                </div>
            </div>
        </AppLayout>
    );
}
