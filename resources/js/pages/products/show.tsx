import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatRupiah } from '@/lib/format';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, Pencil } from 'lucide-react';
import { FormEvent } from 'react';

interface Movement {
    id: number;
    created_at: string | null;
    type: 'in' | 'out' | 'adjustment';
    quantity: number;
    balance_after: number | null;
    reference: string;
    note: string | null;
    created_by: string | null;
}

interface Props {
    product: {
        id: number;
        sku: string;
        name: string;
        category: { id: number; name: string } | null;
        cost_price: string;
        selling_price: string;
        reorder_level: number;
        current_stock: number;
        is_low_stock: boolean;
    };
    totals: { total_in: number; total_out: number; movements_count: number };
    movements: {
        data: Movement[];
        links: { url: string | null; label: string; active: boolean }[];
        from: number | null;
        to: number | null;
        total: number;
    };
    filters: { type: string };
    canWrite: boolean;
}

const typeTabs = [
    { value: 'all', label: 'All movements' },
    { value: 'in', label: 'Stock in' },
    { value: 'out', label: 'Stock out' },
    { value: 'adjustment', label: 'Adjustments' },
];

function typeBadge(type: Movement['type']) {
    if (type === 'in') return <span className="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-800">In</span>;
    if (type === 'out') return <span className="rounded-full bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-800">Out</span>;
    return <span className="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800">Adjustment</span>;
}

export default function ProductShow({ product, totals, movements, filters, canWrite }: Props) {
    const { flash } = usePage<SharedData>().props;
    const { data, setData, post, processing, errors, reset } = useForm({ quantity: '', note: '' });

    const submitAdjustment = (e: FormEvent) => {
        e.preventDefault();
        post(`/products/${product.id}/adjustments`, {
            preserveScroll: true,
            onSuccess: () => reset(),
        });
    };

    const summary = [
        { label: 'Current stock', value: String(product.current_stock), detail: `Reorder level ${product.reorder_level}` },
        { label: 'Total in', value: `+${totals.total_in}`, detail: 'All positive movements' },
        { label: 'Total out', value: `-${totals.total_out}`, detail: 'All negative movements' },
        { label: 'Movements', value: String(totals.movements_count), detail: 'Rows in the stock ledger' },
    ];

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Products', href: '/products' },
                { title: product.sku, href: `/products/${product.id}` },
            ]}
        >
            <Head title={`${product.sku} — ${product.name}`} />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <Link href="/products" className="text-muted-foreground inline-flex items-center gap-1 text-sm hover:underline">
                            <ArrowLeft className="size-4" /> Back to products
                        </Link>
                        <h1 className="mt-1 flex flex-wrap items-center gap-2 text-2xl font-bold tracking-tight">
                            {product.name}
                            {product.is_low_stock ? (
                                <span className="rounded-full bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-800">
                                    Low stock (≤ {product.reorder_level})
                                </span>
                            ) : (
                                <span className="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-800">Stock OK</span>
                            )}
                        </h1>
                        <p className="text-muted-foreground text-sm">
                            <span className="font-mono">{product.sku}</span> · {product.category?.name ?? 'No category'} · Cost{' '}
                            {formatRupiah(product.cost_price)} · Selling {formatRupiah(product.selling_price)}
                        </p>
                    </div>
                    {canWrite && (
                        <Button variant="outline" asChild>
                            <Link href={`/products/${product.id}/edit`}>
                                <Pencil className="size-4" /> Edit product
                            </Link>
                        </Button>
                    )}
                </div>

                {flash.success && (
                    <div className="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">{flash.success}</div>
                )}
                {flash.error && <div className="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900">{flash.error}</div>}
                {!canWrite && (
                    <div className="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                        You are signed in as <strong>viewer</strong> (read-only). Stock adjustments are disabled and blocked server-side.
                    </div>
                )}

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    {summary.map((card) => (
                        <div key={card.label} className="rounded-xl border bg-white p-5 shadow-sm dark:bg-neutral-900">
                            <p className="text-xs font-bold tracking-wide text-neutral-500 uppercase">{card.label}</p>
                            <p className="mt-2 text-2xl font-extrabold">{card.value}</p>
                            <p className="text-muted-foreground mt-1 text-sm">{card.detail}</p>
                        </div>
                    ))}
                </div>

                <div className="grid items-start gap-4 xl:grid-cols-3">
                    <div className="flex flex-col gap-3 xl:col-span-2">
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <h2 className="font-semibold">Stock movement history</h2>
                            <div className="flex gap-1">
                                {typeTabs.map((tab) => (
                                    <Link
                                        key={tab.value}
                                        href={`/products/${product.id}?type=${tab.value}`}
                                        preserveScroll
                                        className={`rounded-md border px-3 py-1 text-sm ${
                                            filters.type === tab.value
                                                ? 'bg-emerald-700 font-semibold text-white'
                                                : 'bg-white hover:bg-neutral-50 dark:bg-neutral-900'
                                        }`}
                                    >
                                        {tab.label}
                                    </Link>
                                ))}
                            </div>
                        </div>

                        <div className="overflow-x-auto rounded-xl border bg-white shadow-sm dark:bg-neutral-900">
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="border-b bg-neutral-50 text-left dark:bg-neutral-800">
                                        <th className="px-4 py-3 font-semibold">Date</th>
                                        <th className="px-4 py-3 font-semibold">Type</th>
                                        <th className="px-4 py-3 text-right font-semibold">Quantity</th>
                                        <th className="px-4 py-3 text-right font-semibold">Balance after</th>
                                        <th className="px-4 py-3 font-semibold">Reference</th>
                                        <th className="px-4 py-3 font-semibold">Note</th>
                                        <th className="px-4 py-3 font-semibold">By</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {movements.data.map((movement) => (
                                        <tr key={movement.id}>
                                            <td className="px-4 py-3 whitespace-nowrap">{movement.created_at ?? '—'}</td>
                                            <td className="px-4 py-3">{typeBadge(movement.type)}</td>
                                            <td
                                                className={`px-4 py-3 text-right font-bold ${movement.quantity >= 0 ? 'text-emerald-700' : 'text-red-700'}`}
                                            >
                                                {movement.quantity >= 0 ? '+' : ''}
                                                {movement.quantity}
                                            </td>
                                            <td className="px-4 py-3 text-right font-semibold">{movement.balance_after ?? '—'}</td>
                                            <td className="px-4 py-3">{movement.reference}</td>
                                            <td className="text-muted-foreground px-4 py-3">{movement.note ?? '—'}</td>
                                            <td className="px-4 py-3">{movement.created_by ?? '—'}</td>
                                        </tr>
                                    ))}
                                    {movements.data.length === 0 && (
                                        <tr>
                                            <td colSpan={7} className="text-muted-foreground px-4 py-8 text-center">
                                                No {filters.type === 'all' ? '' : `${filters.type} `}movements for this product yet.
                                            </td>
                                        </tr>
                                    )}
                                </tbody>
                            </table>
                        </div>

                        <div className="flex flex-wrap items-center justify-between gap-3 text-sm">
                            <p className="text-muted-foreground">
                                Showing {movements.from ?? 0}–{movements.to ?? 0} of {movements.total} movements
                            </p>
                            <div className="flex gap-1">
                                {movements.links.map((link, i) =>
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

                    {canWrite && (
                        <div className="rounded-xl border bg-white p-5 shadow-sm dark:bg-neutral-900">
                            <h2 className="font-semibold">Manual stock adjustment</h2>
                            <p className="text-muted-foreground mt-1 text-sm">
                                For stock opname corrections. Recorded as an adjustment movement — stock itself is never edited directly, and it
                                cannot go below zero.
                            </p>
                            <form onSubmit={submitAdjustment} className="mt-4 grid gap-4">
                                <div className="grid gap-2">
                                    <Label htmlFor="quantity">Quantity (+ adds, − removes)</Label>
                                    <Input
                                        id="quantity"
                                        type="number"
                                        step="1"
                                        value={data.quantity}
                                        onChange={(e) => setData('quantity', e.target.value)}
                                        placeholder="e.g. -2 or 10"
                                        required
                                    />
                                    <InputError message={errors.quantity} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="note">Reason</Label>
                                    <Input
                                        id="note"
                                        value={data.note}
                                        onChange={(e) => setData('note', e.target.value)}
                                        placeholder="e.g. Stock opname — 2 damaged"
                                        required
                                    />
                                    <InputError message={errors.note} />
                                </div>
                                <Button type="submit" disabled={processing}>
                                    Record adjustment
                                </Button>
                            </form>
                        </div>
                    )}
                </div>
            </div>
        </AppLayout>
    );
}
