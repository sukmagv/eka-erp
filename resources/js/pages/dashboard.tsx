import { formatRupiah } from '@/lib/format';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { AlertTriangle } from 'lucide-react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Dashboard', href: '/dashboard' }];

interface Props {
    stats: {
        revenue_this_month: number;
        revenue_last_month: number;
        revenue_change_percent: number | null;
        open_orders: number;
        unpaid_invoices: number;
        overdue_invoices: number;
        receivables_outstanding: number;
        inventory_value: number;
        active_products: number;
        low_stock_count: number;
    };
    lowStock: { id: number; sku: string; name: string; current_stock: number; reorder_level: number }[];
    revenueByMonth: { label: string; total: number }[];
    recentSalesOrders: {
        id: number;
        code: string;
        customer: string | null;
        status: string;
        total: number;
        payment_status: string | null;
        created_at: string | null;
    }[];
    topProducts: { id: number; sku: string; name: string; quantity_sold: number; revenue: number }[];
    recentPayments: {
        id: number;
        invoice_id: number;
        invoice_code: string | null;
        customer: string | null;
        amount: number;
        method: string;
        paid_at: string | null;
    }[];
    recentMovements: {
        id: number;
        product: string | null;
        type: string;
        quantity: number;
        note: string | null;
        reference_type: string | null;
        created_at: string | null;
    }[];
}

function paymentBadge(status: string | null) {
    if (status === 'paid') return <span className="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-800">Lunas</span>;
    if (status === 'partial') return <span className="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800">Sebagian</span>;
    if (status === 'unpaid') return <span className="rounded-full bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-800">Belum bayar</span>;
    return <span className="rounded-full bg-neutral-100 px-2 py-0.5 text-xs font-semibold text-neutral-600">Draft</span>;
}

export default function Dashboard({ stats, lowStock, revenueByMonth, recentSalesOrders, recentMovements, topProducts, recentPayments }: Props) {
    const { auth } = usePage<SharedData>().props;
    const maxRevenue = Math.max(...revenueByMonth.map((m) => m.total), 1);

    const cards = [
        {
            label: 'Pendapatan bulan ini',
            value: formatRupiah(stats.revenue_this_month),
            detail:
                stats.revenue_change_percent === null
                    ? 'Dari pembayaran (payments)'
                    : `${stats.revenue_change_percent >= 0 ? '▲' : '▼'} ${Math.abs(stats.revenue_change_percent)}% dari bulan lalu (${formatRupiah(stats.revenue_last_month)})`,
            href: '/invoices?status=paid',
        },
        {
            label: 'Piutang belum tertagih',
            value: formatRupiah(stats.receivables_outstanding),
            detail:
                stats.overdue_invoices > 0
                    ? `${stats.unpaid_invoices} invoice belum lunas · ${stats.overdue_invoices} lewat jatuh tempo`
                    : `${stats.unpaid_invoices} invoice belum lunas`,
            href: '/invoices?status=partial',
            warn: stats.overdue_invoices > 0,
        },
        {
            label: 'Sales order terbuka',
            value: String(stats.open_orders),
            detail: 'Draft + terkonfirmasi',
            href: '/sales-orders?status=confirmed',
        },
        {
            label: 'Nilai inventori',
            value: formatRupiah(stats.inventory_value),
            detail: `${stats.active_products} produk aktif · stok × harga modal`,
            href: '/products',
        },
        {
            label: 'Stok menipis',
            value: `${stats.low_stock_count} produk`,
            detail: stats.low_stock_count > 0 ? 'Perlu purchase order' : 'Semua stok aman',
            href: '/products',
            warn: stats.low_stock_count > 0,
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-end justify-between gap-2">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">Selamat datang, {auth.user.name}</h1>
                        <p className="text-muted-foreground text-sm">
                            Semua angka di halaman ini turunan — pendapatan dari payments, stok dari stock_movements. Tidak ada yang di-hardcode.
                        </p>
                    </div>
                    <span className="rounded-full border px-3 py-1 text-sm capitalize">{auth.user.role}</span>
                </div>

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
                    {cards.map((card) => (
                        <Link
                            key={card.label}
                            href={card.href}
                            className="rounded-xl border bg-white p-5 shadow-sm transition hover:border-emerald-300 hover:shadow dark:bg-neutral-900"
                        >
                            <p className="text-xs font-bold tracking-wide text-neutral-500 uppercase">{card.label}</p>
                            <p className={`mt-2 text-xl font-extrabold break-words xl:text-2xl ${card.warn ? 'text-amber-600' : ''}`}>{card.value}</p>
                            <p className={`mt-1 text-sm ${card.warn ? 'text-amber-600' : 'text-emerald-700'}`}>{card.detail}</p>
                        </Link>
                    ))}
                </div>

                <div className="grid gap-4 xl:grid-cols-3">
                    <div className="rounded-xl border bg-white p-5 shadow-sm xl:col-span-2 dark:bg-neutral-900">
                        <h2 className="mb-4 font-semibold">Pendapatan 6 bulan terakhir</h2>
                        <div className="flex h-44 items-end gap-3 border-b">
                            {revenueByMonth.map((month, i) => (
                                <div
                                    key={i}
                                    title={`${month.label}: ${formatRupiah(month.total)}`}
                                    className="flex-1 rounded-t-lg bg-gradient-to-t from-emerald-700 to-emerald-500"
                                    style={{ height: `${Math.max((month.total / maxRevenue) * 100, 2)}%` }}
                                />
                            ))}
                        </div>
                        <div className="mt-2 flex gap-3">
                            {revenueByMonth.map((month, i) => (
                                <span key={i} className="flex-1 text-center text-xs text-neutral-500">
                                    {month.label}
                                </span>
                            ))}
                        </div>
                    </div>

                    <div className="rounded-xl border bg-white p-5 shadow-sm dark:bg-neutral-900">
                        <h2 className="mb-3 flex items-center gap-2 font-semibold">
                            <AlertTriangle className="size-4 text-amber-600" /> Stok di bawah batas
                        </h2>
                        {lowStock.length === 0 ? (
                            <p className="text-muted-foreground text-sm">Tidak ada produk di bawah reorder level.</p>
                        ) : (
                            <ul className="divide-y">
                                {lowStock.map((p) => (
                                    <li key={p.id} className="flex items-center justify-between py-3 text-sm">
                                        <span>
                                            <Link href={`/products/${p.id}`} className="font-medium hover:text-emerald-700 hover:underline">
                                                {p.name}
                                            </Link>
                                            <span className="text-muted-foreground block">
                                                Sisa {p.current_stock} · batas {p.reorder_level}
                                            </span>
                                        </span>
                                        <span className="rounded-full bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-800">Menipis</span>
                                    </li>
                                ))}
                            </ul>
                        )}
                        <Link href="/products" className="mt-3 inline-block text-sm font-medium text-emerald-700 hover:underline">
                            Lihat semua produk →
                        </Link>
                    </div>
                </div>

                <div className="grid gap-4 xl:grid-cols-2">
                    <div className="rounded-xl border bg-white p-5 shadow-sm dark:bg-neutral-900">
                        <h2 className="mb-3 font-semibold">Produk terlaris</h2>
                        {topProducts.length === 0 ? (
                            <p className="text-muted-foreground text-sm">Belum ada penjualan terkonfirmasi.</p>
                        ) : (
                            <ul className="divide-y">
                                {topProducts.map((product, i) => (
                                    <li key={product.id} className="flex items-center justify-between gap-2 py-3 text-sm">
                                        <span>
                                            <span className="text-muted-foreground mr-2 font-semibold">{i + 1}.</span>
                                            <Link href={`/products/${product.id}`} className="font-medium hover:text-emerald-700 hover:underline">
                                                {product.name}
                                            </Link>
                                            <span className="text-muted-foreground block">{product.sku}</span>
                                        </span>
                                        <span className="text-right">
                                            <span className="font-bold">{product.quantity_sold} terjual</span>
                                            <span className="text-muted-foreground block">{formatRupiah(product.revenue)}</span>
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>

                    <div className="rounded-xl border bg-white p-5 shadow-sm dark:bg-neutral-900">
                        <h2 className="mb-3 font-semibold">Pembayaran terakhir</h2>
                        {recentPayments.length === 0 ? (
                            <p className="text-muted-foreground text-sm">Belum ada pembayaran tercatat.</p>
                        ) : (
                            <ul className="divide-y">
                                {recentPayments.map((payment) => (
                                    <li key={payment.id} className="flex items-center justify-between gap-2 py-3 text-sm">
                                        <span>
                                            <Link href={`/invoices/${payment.invoice_id}`} className="font-medium hover:text-emerald-700 hover:underline">
                                                {payment.invoice_code}
                                            </Link>{' '}
                                            · {payment.customer}
                                            <span className="text-muted-foreground block capitalize">
                                                {payment.method} · {payment.paid_at}
                                            </span>
                                        </span>
                                        <span className="font-bold text-emerald-700">{formatRupiah(payment.amount)}</span>
                                    </li>
                                ))}
                            </ul>
                        )}
                        <Link href="/invoices" className="mt-3 inline-block text-sm font-medium text-emerald-700 hover:underline">
                            Lihat semua invoice →
                        </Link>
                    </div>
                </div>

                <div className="grid gap-4 xl:grid-cols-2">
                    <div className="rounded-xl border bg-white p-5 shadow-sm dark:bg-neutral-900">
                        <h2 className="mb-3 font-semibold">Sales order terbaru</h2>
                        {recentSalesOrders.length === 0 ? (
                            <p className="text-muted-foreground text-sm">Belum ada sales order.</p>
                        ) : (
                            <ul className="divide-y">
                                {recentSalesOrders.map((o) => (
                                    <li key={o.id} className="flex items-center justify-between gap-2 py-3 text-sm">
                                        <span>
                                            <Link href={`/sales-orders/${o.id}`} className="font-medium hover:text-emerald-700 hover:underline">{o.code}</Link> · {o.customer}
                                            <span className="text-muted-foreground block capitalize">
                                                {o.status} · {o.created_at}
                                            </span>
                                        </span>
                                        <span className="flex items-center gap-2">
                                            {formatRupiah(o.total)} {paymentBadge(o.payment_status)}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>

                    <div className="rounded-xl border bg-white p-5 shadow-sm dark:bg-neutral-900">
                        <h2 className="mb-3 font-semibold">Aktivitas stok terakhir</h2>
                        {recentMovements.length === 0 ? (
                            <p className="text-muted-foreground text-sm">Belum ada pergerakan stok.</p>
                        ) : (
                            <ul className="divide-y">
                                {recentMovements.map((m) => (
                                    <li key={m.id} className="flex items-center justify-between gap-2 py-3 text-sm">
                                        <span>
                                            <span className="font-medium">{m.product}</span>
                                            <span className="text-muted-foreground block">
                                                {m.note ?? m.type} · {m.created_at}
                                            </span>
                                        </span>
                                        <span className={`font-bold ${m.quantity >= 0 ? 'text-emerald-700' : 'text-red-700'}`}>
                                            {m.quantity >= 0 ? '+' : ''}
                                            {m.quantity}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
