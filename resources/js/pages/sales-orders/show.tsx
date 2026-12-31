import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatRupiah } from '@/lib/format';
import { type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft, Ban, CheckCircle2, FileText, PackageMinus, Pencil, Trash2 } from 'lucide-react';
import PaymentStatusBadge, { type PaymentStatus } from '../invoices/payment-status-badge';
import StatusBadge, { formatOrderDate, type SalesOrderStatus } from './status-badge';

interface Props {
    salesOrder: {
        id: number;
        code: string;
        order_date: string | null;
        status: SalesOrderStatus;
        total: string;
        notes: string | null;
        customer: { id: number; name: string; email: string | null; phone: string | null } | null;
        creator: { id: number; name: string } | null;
        invoice: {
            id: number;
            code: string;
            total: string;
            due_date: string | null;
            amount_paid: number;
            amount_remaining: number;
            payment_status: PaymentStatus;
            is_overdue: boolean;
        } | null;
        items: {
            id: number;
            quantity: number;
            unit_price: string;
            product: { id: number; sku: string; name: string } | null;
        }[];
    };
    canWrite: boolean;
}

export default function SalesOrderShow({ salesOrder, canWrite }: Props) {
    const { flash } = usePage<SharedData>().props;
    const isDraft = salesOrder.status === 'draft';
    const isConfirmed = salesOrder.status === 'confirmed';
    const totalQty = salesOrder.items.reduce((sum, item) => sum + item.quantity, 0);

    const destroy = () => {
        if (confirm(`Delete draft ${salesOrder.code}? This cannot be undone.`)) {
            router.delete(`/sales-orders/${salesOrder.id}`);
        }
    };

    const confirmOrder = () => {
        if (
            confirm(
                `Confirm ${salesOrder.code}? Stock will decrease by ${totalQty} unit(s) across ${salesOrder.items.length} product(s), with movement rows logged. If any product does not have enough stock, the whole confirmation is refused. The order can no longer be edited.`,
            )
        ) {
            router.post(`/sales-orders/${salesOrder.id}/confirm`);
        }
    };

    const completeOrder = () => {
        if (confirm(`Complete ${salesOrder.code}? Stock already left at confirmation, so nothing moves — this just closes the order.`)) {
            router.post(`/sales-orders/${salesOrder.id}/complete`);
        }
    };

    const generateInvoice = () => {
        if (
            confirm(
                `Generate an invoice for ${salesOrder.code} (${formatRupiah(salesOrder.total)})? It will be due in 14 days, and this order can then no longer be cancelled.`,
            )
        ) {
            router.post(`/sales-orders/${salesOrder.id}/invoice`);
        }
    };

    const cancelOrder = () => {
        const message = isDraft
            ? `Cancel draft ${salesOrder.code}? No stock has moved, so nothing else changes.`
            : `Cancel ${salesOrder.code}? The issued stock (${totalQty} unit(s)) will be returned with movement rows.`;
        if (confirm(message)) {
            router.post(`/sales-orders/${salesOrder.id}/cancel`);
        }
    };




    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Sales Orders', href: '/sales-orders' },
                { title: salesOrder.code, href: `/sales-orders/${salesOrder.id}` },
            ]}
        >
            <Head title={`${salesOrder.code} — Sales Order`} />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <Link href="/sales-orders" className="text-muted-foreground inline-flex items-center gap-1 text-sm hover:underline">
                            <ArrowLeft className="size-4" /> Back to sales orders
                        </Link>
                        <h1 className="mt-1 flex flex-wrap items-center gap-2 text-2xl font-bold tracking-tight">
                            <span className="font-mono">{salesOrder.code}</span>
                            <StatusBadge status={salesOrder.status} />
                        </h1>
                        <p className="text-muted-foreground text-sm">
                            {salesOrder.customer?.name ?? 'No customer'} · Ordered {formatOrderDate(salesOrder.order_date)}
                            {salesOrder.creator && <> · Created by {salesOrder.creator.name}</>}
                        </p>
                    </div>
                    {canWrite && (isDraft || isConfirmed || salesOrder.status === 'completed') && (
                        <div className="flex flex-wrap gap-2">
                            {isDraft && (
                                <>
                                    <Button onClick={confirmOrder}>
                                        <PackageMinus className="size-4" /> Confirm order
                                    </Button>
                                    <Button variant="outline" asChild>
                                        <Link href={`/sales-orders/${salesOrder.id}/edit`}>
                                            <Pencil className="size-4" /> Edit draft
                                        </Link>
                                    </Button>
                                    <Button variant="outline" onClick={destroy}>
                                        <Trash2 className="size-4 text-red-600" /> Delete draft
                                    </Button>
                                </>
                            )}
                            {isConfirmed && (
                                <Button onClick={completeOrder}>
                                    <CheckCircle2 className="size-4" /> Complete order
                                </Button>
                            )}
                            {(isConfirmed || salesOrder.status === 'completed') && !salesOrder.invoice && (
                                <Button variant={isConfirmed ? 'outline' : 'default'} onClick={generateInvoice}>
                                    <FileText className="size-4" /> Generate invoice
                                </Button>
                            )}
                            {(isDraft || isConfirmed) && (
                                <Button variant="outline" onClick={cancelOrder}>
                                    <Ban className="size-4 text-red-600" /> Cancel order
                                </Button>
                            )}
                        </div>
                    )}
                </div>

                {flash.success && (
                    <div className="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">{flash.success}</div>
                )}
                {flash.error && <div className="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900">{flash.error}</div>}
                {isDraft && (
                    <div className="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                        This order is a <strong>draft</strong> — no stock has moved yet. Confirming it issues the stock and logs movement rows; if any
                        product does not have enough stock, confirmation is refused and the order stays draft. After confirming it can no longer be
                        edited.
                    </div>
                )}
                {isConfirmed && (
                    <div className="rounded-lg border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900">
                        This order is <strong>confirmed</strong> — stock has been issued, so it can no longer be edited or deleted. Complete it to
                        close it, or cancel it to return the issued stock.
                    </div>
                )}
                {!isDraft && !isConfirmed && (
                    <div className="rounded-lg border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900">
                        This order is <strong>{salesOrder.status}</strong>, so it can no longer be changed.
                    </div>
                )}

                {salesOrder.invoice && (
                    <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-white p-4 shadow-sm dark:bg-neutral-900">
                        <div className="flex flex-wrap items-center gap-2 text-sm">
                            <FileText className="size-4 text-emerald-700" />
                            <span>
                                Invoice{' '}
                                <Link href={`/invoices/${salesOrder.invoice.id}`} className="font-mono font-semibold hover:text-emerald-700 hover:underline">
                                    {salesOrder.invoice.code}
                                </Link>{' '}
                                · {formatRupiah(salesOrder.invoice.total)} · {formatRupiah(salesOrder.invoice.amount_remaining)} remaining · due{' '}
                                {formatOrderDate(salesOrder.invoice.due_date)}
                            </span>
                            <PaymentStatusBadge status={salesOrder.invoice.payment_status} overdue={salesOrder.invoice.is_overdue} />
                        </div>
                        <Button variant="outline" size="sm" asChild>
                            <Link href={`/invoices/${salesOrder.invoice.id}`}>View invoice</Link>
                        </Button>
                    </div>
                )}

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
                            {salesOrder.items.map((item) => (
                                <tr key={item.id}>
                                    <td className="px-4 py-3 font-mono text-xs">{item.product?.sku ?? '—'}</td>
                                    <td className="px-4 py-3 font-medium">
                                        {item.product ? (
                                            <Link href={`/products/${item.product.id}`} className="hover:text-emerald-700 hover:underline">
                                                {item.product.name}
                                            </Link>
                                        ) : (
                                            'Deleted product'
                                        )}
                                    </td>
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
                                <td className="px-4 py-3 text-right font-bold">{formatRupiah(salesOrder.total)}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                {salesOrder.notes && (
                    <div className="max-w-3xl rounded-xl border bg-white p-4 shadow-sm dark:bg-neutral-900">
                        <h2 className="text-sm font-semibold">Notes</h2>
                        <p className="text-muted-foreground mt-1 text-sm whitespace-pre-line">{salesOrder.notes}</p>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
