import ExportCsvButton from '@/components/erp/export-csv-button';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { formatRupiah } from '@/lib/format';
import { type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Eye, Pencil, Plus, Search, Trash2 } from 'lucide-react';
import { FormEvent, useState } from 'react';
import StatusBadge, { formatOrderDate, type PurchaseOrderStatus } from './status-badge';

interface PurchaseOrder {
    id: number;
    code: string;
    order_date: string | null;
    status: PurchaseOrderStatus;
    total: string;
    items_count: number;
    supplier: { id: number; name: string } | null;
}

interface Props {
    purchaseOrders: {
        data: PurchaseOrder[];
        links: { url: string | null; label: string; active: boolean }[];
        from: number | null;
        to: number | null;
        total: number;
    };
    filters: { search: string; status: string };
    statuses: PurchaseOrderStatus[];
    canWrite: boolean;
}

export default function PurchaseOrdersIndex({ purchaseOrders, filters, statuses, canWrite }: Props) {
    const { flash } = usePage<SharedData>().props;
    const [search, setSearch] = useState(filters.search);
    const [status, setStatus] = useState(filters.status);

    const applyFilters = (next: { search: string; status: string }) => {
        router.get('/purchase-orders', next, { preserveState: true, replace: true });
    };

    const submitSearch = (e: FormEvent) => {
        e.preventDefault();
        applyFilters({ search, status });
    };

    const destroy = (order: PurchaseOrder) => {
        if (confirm(`Delete draft ${order.code} (${order.supplier?.name ?? 'no supplier'})? This cannot be undone.`)) {
            router.delete(`/purchase-orders/${order.id}`, { preserveScroll: true });
        }
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Purchase Orders', href: '/purchase-orders' }]}>
            <Head title="Purchase Orders" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">Purchase Orders</h1>
                        <p className="text-muted-foreground text-sm">
                            Drafts can be edited or deleted. Confirming an order receives stock into the ledger; cancelling a confirmed order reverses it.
                        </p>
                    </div>
                    <div className="flex gap-2">
                        <ExportCsvButton basePath="/purchase-orders" filters={{ search: filters.search, status: filters.status }} />
                        {canWrite && (
                            <Button asChild>
                                <Link href="/purchase-orders/create">
                                    <Plus className="size-4" /> New purchase order
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>

                {flash.success && (
                    <div className="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">{flash.success}</div>
                )}
                {flash.error && <div className="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900">{flash.error}</div>}
                {!canWrite && (
                    <div className="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                        You are signed in as <strong>viewer</strong> (read-only). Create / edit / delete are disabled and blocked server-side.
                    </div>
                )}

                <form onSubmit={submitSearch} className="flex flex-wrap gap-2">
                    <Input
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        placeholder="Search code or supplier…"
                        className="max-w-xs"
                        aria-label="Search purchase orders"
                    />
                    <select
                        value={status}
                        onChange={(e) => {
                            setStatus(e.target.value);
                            applyFilters({ search, status: e.target.value });
                        }}
                        className="border-input bg-background h-9 rounded-md border px-3 text-sm capitalize"
                        aria-label="Filter by status"
                    >
                        <option value="">All statuses</option>
                        {statuses.map((s) => (
                            <option key={s} value={s}>
                                {s}
                            </option>
                        ))}
                    </select>
                    <Button type="submit" variant="outline">
                        <Search className="size-4" /> Search
                    </Button>
                </form>

                <div className="overflow-x-auto rounded-xl border bg-white shadow-sm dark:bg-neutral-900">
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="border-b bg-neutral-50 text-left dark:bg-neutral-800">
                                <th className="px-4 py-3 font-semibold">Code</th>
                                <th className="px-4 py-3 font-semibold">Supplier</th>
                                <th className="px-4 py-3 font-semibold">Order date</th>
                                <th className="px-4 py-3 text-right font-semibold">Items</th>
                                <th className="px-4 py-3 text-right font-semibold">Total</th>
                                <th className="px-4 py-3 font-semibold">Status</th>
                                <th className="px-4 py-3 text-right font-semibold">Actions</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {purchaseOrders.data.map((order) => (
                                <tr key={order.id}>
                                    <td className="px-4 py-3 font-mono text-xs">
                                        <Link href={`/purchase-orders/${order.id}`} className="hover:text-emerald-700 hover:underline">
                                            {order.code}
                                        </Link>
                                    </td>
                                    <td className="px-4 py-3 font-medium">{order.supplier?.name ?? '—'}</td>
                                    <td className="px-4 py-3">{formatOrderDate(order.order_date)}</td>
                                    <td className="px-4 py-3 text-right">{order.items_count}</td>
                                    <td className="px-4 py-3 text-right font-semibold">{formatRupiah(order.total)}</td>
                                    <td className="px-4 py-3">
                                        <StatusBadge status={order.status} />
                                    </td>
                                    <td className="px-4 py-3">
                                        <div className="flex justify-end gap-1">
                                            <Button variant="ghost" size="sm" asChild>
                                                <Link href={`/purchase-orders/${order.id}`} aria-label={`View ${order.code}`}>
                                                    <Eye className="size-4" />
                                                </Link>
                                            </Button>
                                            {canWrite && order.status === 'draft' && (
                                                <>
                                                    <Button variant="ghost" size="sm" asChild>
                                                        <Link href={`/purchase-orders/${order.id}/edit`} aria-label={`Edit ${order.code}`}>
                                                            <Pencil className="size-4" />
                                                        </Link>
                                                    </Button>
                                                    <Button
                                                        variant="ghost"
                                                        size="sm"
                                                        onClick={() => destroy(order)}
                                                        aria-label={`Delete ${order.code}`}
                                                    >
                                                        <Trash2 className="size-4 text-red-600" />
                                                    </Button>
                                                </>
                                            )}
                                        </div>
                                    </td>
                                </tr>
                            ))}
                            {purchaseOrders.data.length === 0 && (
                                <tr>
                                    <td colSpan={7} className="text-muted-foreground px-4 py-8 text-center">
                                        No purchase orders match your search.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>

                <div className="flex flex-wrap items-center justify-between gap-3 text-sm">
                    <p className="text-muted-foreground">
                        Showing {purchaseOrders.from ?? 0}–{purchaseOrders.to ?? 0} of {purchaseOrders.total} purchase orders
                    </p>
                    <div className="flex gap-1">
                        {purchaseOrders.links.map((link, i) =>
                            link.url ? (
                                <Link
                                    key={i}
                                    href={link.url}
                                    preserveScroll
                                    className={`rounded-md border px-3 py-1 ${link.active ? 'bg-emerald-700 font-semibold text-white' : 'bg-white hover:bg-neutral-50'}`}
                                    dangerouslySetInnerHTML={{ __html: link.label }}
                                />
                            ) : (
                                <span
                                    key={i}
                                    className="rounded-md border px-3 py-1 text-neutral-400"
                                    dangerouslySetInnerHTML={{ __html: link.label }}
                                />
                            ),
                        )}
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
