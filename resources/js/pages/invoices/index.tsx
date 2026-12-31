import ExportCsvButton from '@/components/erp/export-csv-button';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { formatRupiah } from '@/lib/format';
import { type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Eye, Search } from 'lucide-react';
import { FormEvent, useState } from 'react';
import { formatOrderDate } from '../sales-orders/status-badge';
import PaymentStatusBadge, { type PaymentStatus } from './payment-status-badge';

interface Invoice {
    id: number;
    code: string;
    total: string;
    due_date: string | null;
    amount_paid: number;
    amount_remaining: number;
    payment_status: PaymentStatus;
    is_overdue: boolean;
    sales_order: {
        id: number;
        code: string;
        customer: { id: number; name: string } | null;
    } | null;
}

interface Props {
    invoices: {
        data: Invoice[];
        links: { url: string | null; label: string; active: boolean }[];
        from: number | null;
        to: number | null;
        total: number;
    };
    filters: { search: string; status: string };
    statuses: PaymentStatus[];
    canWrite: boolean;
}

export default function InvoicesIndex({ invoices, filters, statuses, canWrite }: Props) {
    const { flash } = usePage<SharedData>().props;
    const [search, setSearch] = useState(filters.search);
    const [status, setStatus] = useState(filters.status);

    const applyFilters = (next: { search: string; status: string }) => {
        router.get('/invoices', next, { preserveState: true, replace: true });
    };

    const submitSearch = (e: FormEvent) => {
        e.preventDefault();
        applyFilters({ search, status });
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Invoices', href: '/invoices' }]}>
            <Head title="Invoices" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">Invoices</h1>
                        <p className="text-muted-foreground text-sm">
                            Generated from confirmed or completed sales orders. Payment status is derived from recorded payments — unpaid, partial, or
                            paid — never typed in by hand.
                        </p>
                    </div>
                    <ExportCsvButton basePath="/invoices" filters={{ search: filters.search, status: filters.status }} />
                </div>

                {flash.success && (
                    <div className="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">{flash.success}</div>
                )}
                {flash.error && <div className="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900">{flash.error}</div>}
                {!canWrite && (
                    <div className="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                        You are signed in as <strong>viewer</strong> (read-only). Recording payments is disabled and blocked server-side.
                    </div>
                )}

                <form onSubmit={submitSearch} className="flex flex-wrap gap-2">
                    <Input
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        placeholder="Search invoice, order or customer…"
                        className="max-w-xs"
                        aria-label="Search invoices"
                    />
                    <select
                        value={status}
                        onChange={(e) => {
                            setStatus(e.target.value);
                            applyFilters({ search, status: e.target.value });
                        }}
                        className="border-input bg-background h-9 rounded-md border px-3 text-sm capitalize"
                        aria-label="Filter by payment status"
                    >
                        <option value="">All payment statuses</option>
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
                                <th className="px-4 py-3 font-semibold">Customer</th>
                                <th className="px-4 py-3 font-semibold">Sales order</th>
                                <th className="px-4 py-3 font-semibold">Due date</th>
                                <th className="px-4 py-3 text-right font-semibold">Total</th>
                                <th className="px-4 py-3 text-right font-semibold">Paid</th>
                                <th className="px-4 py-3 text-right font-semibold">Remaining</th>
                                <th className="px-4 py-3 font-semibold">Status</th>
                                <th className="px-4 py-3 text-right font-semibold">Actions</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {invoices.data.map((invoice) => (
                                <tr key={invoice.id}>
                                    <td className="px-4 py-3 font-mono text-xs">
                                        <Link href={`/invoices/${invoice.id}`} className="hover:text-emerald-700 hover:underline">
                                            {invoice.code}
                                        </Link>
                                    </td>
                                    <td className="px-4 py-3 font-medium">{invoice.sales_order?.customer?.name ?? '—'}</td>
                                    <td className="px-4 py-3 font-mono text-xs">
                                        {invoice.sales_order ? (
                                            <Link href={`/sales-orders/${invoice.sales_order.id}`} className="hover:text-emerald-700 hover:underline">
                                                {invoice.sales_order.code}
                                            </Link>
                                        ) : (
                                            '—'
                                        )}
                                    </td>
                                    <td className={`px-4 py-3 ${invoice.is_overdue ? 'font-semibold text-red-700' : ''}`}>
                                        {formatOrderDate(invoice.due_date)}
                                    </td>
                                    <td className="px-4 py-3 text-right font-semibold">{formatRupiah(invoice.total)}</td>
                                    <td className="px-4 py-3 text-right">{formatRupiah(invoice.amount_paid)}</td>
                                    <td className="px-4 py-3 text-right font-semibold">{formatRupiah(invoice.amount_remaining)}</td>
                                    <td className="px-4 py-3">
                                        <PaymentStatusBadge status={invoice.payment_status} overdue={invoice.is_overdue} />
                                    </td>
                                    <td className="px-4 py-3">
                                        <div className="flex justify-end">
                                            <Button variant="ghost" size="sm" asChild>
                                                <Link href={`/invoices/${invoice.id}`} aria-label={`View ${invoice.code}`}>
                                                    <Eye className="size-4" />
                                                </Link>
                                            </Button>
                                        </div>
                                    </td>
                                </tr>
                            ))}
                            {invoices.data.length === 0 && (
                                <tr>
                                    <td colSpan={9} className="text-muted-foreground px-4 py-8 text-center">
                                        No invoices match your search. Generate one from a confirmed sales order.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>

                <div className="flex flex-wrap items-center justify-between gap-3 text-sm">
                    <p className="text-muted-foreground">
                        Showing {invoices.from ?? 0}–{invoices.to ?? 0} of {invoices.total} invoices
                    </p>
                    <div className="flex gap-1">
                        {invoices.links.map((link, i) =>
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
