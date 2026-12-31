import ExportCsvButton from '@/components/erp/export-csv-button';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatRupiah } from '@/lib/format';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { History, Pencil, Plus, Search, Trash2 } from 'lucide-react';
import { FormEvent, useState } from 'react';

interface Product {
    id: number;
    sku: string;
    name: string;
    category: { id: number; name: string } | null;
    cost_price: string;
    selling_price: string;
    reorder_level: number;
    current_stock: number;
    is_low_stock: boolean;
}

interface Props {
    products: {
        data: Product[];
        links: { url: string | null; label: string; active: boolean }[];
        from: number | null;
        to: number | null;
        total: number;
    };
    filters: { search: string };
    canWrite: boolean;
}

export default function ProductsIndex({ products, filters, canWrite }: Props) {
    const { flash } = usePage<SharedData>().props;
    const [search, setSearch] = useState(filters.search);

    const submitSearch = (e: FormEvent) => {
        e.preventDefault();
        router.get('/products', { search }, { preserveState: true, replace: true });
    };

    const destroy = (product: Product) => {
        if (confirm(`Delete ${product.sku} — ${product.name}? Its stock movement history will also be deleted.`)) {
            router.delete(`/products/${product.id}`, { preserveScroll: true });
        }
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Products', href: '/products' }]}>
            <Head title="Products" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">Products</h1>
                        <p className="text-muted-foreground text-sm">Stock is derived from stock_movements — never edited directly.</p>
                    </div>
                    <div className="flex gap-2">
                        <ExportCsvButton basePath="/products" filters={{ search: filters.search }} />
                        {canWrite && (
                            <Button asChild>
                                <Link href="/products/create">
                                    <Plus className="size-4" /> New product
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

                <form onSubmit={submitSearch} className="flex max-w-md gap-2">
                    <Input value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Search name, SKU, or category…" />
                    <Button type="submit" variant="outline">
                        <Search className="size-4" /> Search
                    </Button>
                </form>

                <div className="overflow-x-auto rounded-xl border bg-white shadow-sm dark:bg-neutral-900">
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="border-b bg-neutral-50 text-left dark:bg-neutral-800">
                                <th className="px-4 py-3 font-semibold">SKU</th>
                                <th className="px-4 py-3 font-semibold">Product</th>
                                <th className="px-4 py-3 font-semibold">Category</th>
                                <th className="px-4 py-3 text-right font-semibold">Cost</th>
                                <th className="px-4 py-3 text-right font-semibold">Selling price</th>
                                <th className="px-4 py-3 text-right font-semibold">Stock</th>
                                <th className="px-4 py-3 font-semibold">Status</th>
                                <th className="px-4 py-3 text-right font-semibold">Actions</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {products.data.map((product) => (
                                <tr key={product.id}>
                                    <td className="px-4 py-3 font-mono text-xs">{product.sku}</td>
                                    <td className="px-4 py-3 font-medium">
                                        <Link href={`/products/${product.id}`} className="hover:text-emerald-700 hover:underline">
                                            {product.name}
                                        </Link>
                                    </td>
                                    <td className="px-4 py-3">{product.category?.name ?? '—'}</td>
                                    <td className="px-4 py-3 text-right">{formatRupiah(product.cost_price)}</td>
                                    <td className="px-4 py-3 text-right">{formatRupiah(product.selling_price)}</td>
                                    <td className="px-4 py-3 text-right font-semibold">{product.current_stock}</td>
                                    <td className="px-4 py-3">
                                        {product.is_low_stock ? (
                                            <span className="rounded-full bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-800">
                                                Low stock (≤ {product.reorder_level})
                                            </span>
                                        ) : (
                                            <span className="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-800">OK</span>
                                        )}
                                    </td>
                                    <td className="px-4 py-3">
                                        <div className="flex justify-end gap-1">
                                            <Button variant="ghost" size="sm" asChild>
                                                <Link href={`/products/${product.id}`} aria-label={`Stock history for ${product.sku}`}>
                                                    <History className="size-4" />
                                                </Link>
                                            </Button>
                                            {canWrite && (
                                                <>
                                                    <Button variant="ghost" size="sm" asChild>
                                                        <Link href={`/products/${product.id}/edit`} aria-label={`Edit ${product.sku}`}>
                                                            <Pencil className="size-4" />
                                                        </Link>
                                                    </Button>
                                                    <Button
                                                        variant="ghost"
                                                        size="sm"
                                                        onClick={() => destroy(product)}
                                                        aria-label={`Delete ${product.sku}`}
                                                    >
                                                        <Trash2 className="size-4 text-red-600" />
                                                    </Button>
                                                </>
                                            )}
                                        </div>
                                    </td>
                                </tr>
                            ))}
                            {products.data.length === 0 && (
                                <tr>
                                    <td colSpan={8} className="text-muted-foreground px-4 py-8 text-center">
                                        No products match “{filters.search}”.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>

                <div className="flex flex-wrap items-center justify-between gap-3 text-sm">
                    <p className="text-muted-foreground">
                        Showing {products.from ?? 0}–{products.to ?? 0} of {products.total} products
                    </p>
                    <div className="flex gap-1">
                        {products.links.map((link, i) =>
                            link.url ? (
                                <Link
                                    key={i}
                                    href={link.url}
                                    preserveScroll
                                    className={`rounded-md border px-3 py-1 ${link.active ? 'bg-emerald-700 font-semibold text-white' : 'bg-white hover:bg-neutral-50'}`}
                                    dangerouslySetInnerHTML={{ __html: link.label }}
                                />
                            ) : (
                                <span key={i} className="rounded-md border px-3 py-1 text-neutral-400" dangerouslySetInnerHTML={{ __html: link.label }} />
                            ),
                        )}
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
