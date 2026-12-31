import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatRupiah } from '@/lib/format';
import { type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft, Ban, CheckCircle2, PackageCheck, Pencil, Trash2 } from 'lucide-react';
import StatusBadge, { formatOrderDate, type PurchaseOrderStatus } from './status-badge';

interface Props {
    purchaseOrder: {
        id: number;
        code: string;
        order_date: string | null;
        status: PurchaseOrderStatus;
        total: string;
        notes: string | null;
        supplier: { id: number; name: string; email: string | null; phone: string | null } | null;
        creator: { id: number; name: string } | null;
        items: {
            id: number;
            quantity: number;
            unit_cost: string;
            product: { id: number; sku: string; name: string } | null;
        }[];
    };
    canWrite: boolean;
}

export default function PurchaseOrderShow({ purchaseOrder, canWrite }: Props) {
    const { flash } = usePage<SharedData>().props;
    const isDraft = purchaseOrder.status === 'draft';
    const isConfirmed = purchaseOrder.status === 'confirmed';
    const totalQty = purchaseOrder.items.reduce((sum, item) => sum + item.quantity, 0);

    const destroy = () => {
        if (confirm(`Delete draft ${purchaseOrder.code}? This cannot be undone.`)) {
            router.delete(`/purchase-orders/${purchaseOrder.id}`);
        }
    };

    const confirmOrder = () => {
        if (
            confirm(
                `Confirm ${purchaseOrder.code}? Stock will increase by ${totalQty} unit(s) across ${purchaseOrder.items.length} product(s), with movement rows logged. The order can no longer be edited.`,
            )
        ) {
            router.post(`/purchase-orders/${purchaseOrder.id}/confirm`);
        }
    };

    const completeOrder = () => {
        if (confirm(`Complete ${purchaseOrder.code}? Stock already arrived at confirmation, so nothing moves — this just closes the order.`)) {
            router.post(`/purchase-orders/${purchaseOrder.id}/complete`);
        }
    };

    const cancelOrder = () => {
        const message = isDraft
            ? `Cancel draft ${purchaseOrder.code}? No stock has moved, so nothing else changes.`
            : `Cancel ${purchaseOrder.code}? The received stock (${totalQty} unit(s)) will be reversed with movement rows. This is blocked if that stock is no longer available.`;
        if (confirm(message)) {
            router.post(`/purchase-orders/${purchaseOrder.id}/cancel`);
        }
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Purchase Orders', href: '/purchase-orders' },
                { title: purchaseOrder.code, href: `/purchase-orders/${purchaseOrder.id}` },
            ]}
        >
            <Head title={`${purchaseOrder.code} — Purchase Order`} />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <Link href="/purchase-orders" className="text-muted-foreground inline-flex items-center gap-1 text-sm hover:underline">
                            <ArrowLeft className="size-4" /> Back to purchase orders
                        </Link>
                        <h1 className="mt-1 flex flex-wrap items-center gap-2 text-2xl font-bold tracking-tight">
                            <span className="font-mono">{purchaseOrder.code}</span>
                            <StatusBadge status={purchaseOrder.status} />
                        </h1>
                        <p className="text-muted-foreground text-sm">
                            {purchaseOrder.supplier?.name ?? 'No supplier'} · Ordered {formatOrderDate(purchaseOrder.order_date)}
                            {purchaseOrder.creator && <> · Created by {purchaseOrder.creator.name}</>}
                        </p>
                    </div>
                    {canWrite && (isDraft || isConfirmed) && (
                        <div className="flex flex-wrap gap-2">
                            {isDraft && (
                                <>
                                    <Button onClick={confirmOrder}>
                                        <PackageCheck className="size-4" /> Confirm order
                                    </Button>
                                    <Button variant="outline" asChild>
                                        <Link href={`/purchase-orders/${purchaseOrder.id}/edit`}>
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
                            <Button variant="outline" onClick={cancelOrder}>
                                <Ban className="size-4 text-red-600" /> Cancel order
                            </Button>
                        </div>
                    )}
                </div>

                {flash.success && (
                    <div className="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">{flash.success}</div>
                )}
                {flash.error && <div className="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900">{flash.error}</div>}
                {isDraft && (
                    <div className="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                        This order is a <strong>draft</strong> — no stock has moved yet. Confirming it receives the stock and logs movement rows;
                        after that it can no longer be edited.
                    </div>
                )}
                {isConfirmed && (
                    <div className="rounded-lg border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900">
                        This order is <strong>confirmed</strong> — stock has been received, so it can no longer be edited or deleted. Complete it to
                        close it, or cancel it to reverse the received stock.
                    </div>
                )}
                {!isDraft && !isConfirmed && (
                    <div className="rounded-lg border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900">
                        This order is <strong>{purchaseOrder.status}</strong>, so it can no longer be changed.
                    </div>
                )}

                <div className="overflow-x-auto rounded-xl border bg-white shadow-sm dark:bg-neutral-900">
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="border-b bg-neutral-50 text-left dark:bg-neutral-800">
                                <th className="px-4 py-3 font-semibold">SKU</th>
                                <th className="px-4 py-3 font-semibold">Product</th>
                                <th className="px-4 py-3 text-right font-semibold">Qty</th>
                                <th className="px-4 py-3 text-right font-semibold">Unit cost</th>
                                <th className="px-4 py-3 text-right font-semibold">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {purchaseOrder.items.map((item) => (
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
                                    <td className="px-4 py-3 text-right">{formatRupiah(item.unit_cost)}</td>
                                    <td className="px-4 py-3 text-right font-semibold">{formatRupiah(item.quantity * Number(item.unit_cost))}</td>
                                </tr>
                            ))}
                        </tbody>
                        <tfoot>
                            <tr className="border-t bg-neutral-50 dark:bg-neutral-800">
                                <td colSpan={4} className="px-4 py-3 text-right font-semibold">
                                    Total
                                </td>
                                <td className="px-4 py-3 text-right font-bold">{formatRupiah(purchaseOrder.total)}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                {purchaseOrder.notes && (
                    <div className="max-w-3xl rounded-xl border bg-white p-4 shadow-sm dark:bg-neutral-900">
                        <h2 className="text-sm font-semibold">Notes</h2>
                        <p className="text-muted-foreground mt-1 text-sm whitespace-pre-line">{purchaseOrder.notes}</p>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
