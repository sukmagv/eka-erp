import ExportCsvButton from '@/components/erp/export-csv-button';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Pencil, Plus, Search, Trash2 } from 'lucide-react';
import { FormEvent, useState } from 'react';

export interface Contact {
    id: number;
    name: string;
    email: string | null;
    phone: string | null;
    address: string | null;
    orders_count: number;
}

export interface ContactPage {
    data: Contact[];
    links: { url: string | null; label: string; active: boolean }[];
    from: number | null;
    to: number | null;
    total: number;
}

interface Props {
    /** Plural label, e.g. "Customers" */
    title: string;
    /** Singular label, e.g. "customer" */
    singular: string;
    /** Base path, e.g. "/customers" */
    basePath: string;
    /** Column heading for the related-orders count, e.g. "Sales orders" */
    ordersLabel: string;
    contacts: ContactPage;
    filters: { search: string };
    canWrite: boolean;
}

export default function ContactIndex({ title, singular, basePath, ordersLabel, contacts, filters, canWrite }: Props) {
    const { flash } = usePage<SharedData>().props;
    const [search, setSearch] = useState(filters.search);

    const submitSearch = (e: FormEvent) => {
        e.preventDefault();
        router.get(basePath, { search }, { preserveState: true, replace: true });
    };

    const destroy = (contact: Contact) => {
        if (confirm(`Delete ${singular} ${contact.name}?`)) {
            router.delete(`${basePath}/${contact.id}`, { preserveScroll: true });
        }
    };

    return (
        <AppLayout breadcrumbs={[{ title, href: basePath }]}>
            <Head title={title} />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">{title}</h1>
                        <p className="text-muted-foreground text-sm">
                            {title} with existing orders cannot be deleted — the order history stays intact.
                        </p>
                    </div>
                    <div className="flex gap-2">
                        <ExportCsvButton basePath={basePath} filters={{ search: filters.search }} />
                        {canWrite && (
                            <Button asChild>
                                <Link href={`${basePath}/create`}>
                                    <Plus className="size-4" /> New {singular}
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
                    <Input value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Search name, email, or phone…" />
                    <Button type="submit" variant="outline">
                        <Search className="size-4" /> Search
                    </Button>
                </form>

                <div className="overflow-x-auto rounded-xl border bg-white shadow-sm dark:bg-neutral-900">
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="border-b bg-neutral-50 text-left dark:bg-neutral-800">
                                <th className="px-4 py-3 font-semibold">Name</th>
                                <th className="px-4 py-3 font-semibold">Email</th>
                                <th className="px-4 py-3 font-semibold">Phone</th>
                                <th className="px-4 py-3 font-semibold">Address</th>
                                <th className="px-4 py-3 text-right font-semibold">{ordersLabel}</th>
                                {canWrite && <th className="px-4 py-3 text-right font-semibold">Actions</th>}
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {contacts.data.map((contact) => (
                                <tr key={contact.id}>
                                    <td className="px-4 py-3 font-medium">{contact.name}</td>
                                    <td className="px-4 py-3">{contact.email ?? '—'}</td>
                                    <td className="px-4 py-3">{contact.phone ?? '—'}</td>
                                    <td className="px-4 py-3">{contact.address ?? '—'}</td>
                                    <td className="px-4 py-3 text-right font-semibold">{contact.orders_count}</td>
                                    {canWrite && (
                                        <td className="px-4 py-3">
                                            <div className="flex justify-end gap-1">
                                                <Button variant="ghost" size="sm" asChild>
                                                    <Link href={`${basePath}/${contact.id}/edit`} aria-label={`Edit ${contact.name}`}>
                                                        <Pencil className="size-4" />
                                                    </Link>
                                                </Button>
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() => destroy(contact)}
                                                    aria-label={`Delete ${contact.name}`}
                                                >
                                                    <Trash2 className="size-4 text-red-600" />
                                                </Button>
                                            </div>
                                        </td>
                                    )}
                                </tr>
                            ))}
                            {contacts.data.length === 0 && (
                                <tr>
                                    <td colSpan={6} className="text-muted-foreground px-4 py-8 text-center">
                                        No {title.toLowerCase()} match “{filters.search}”.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>

                <div className="flex flex-wrap items-center justify-between gap-3 text-sm">
                    <p className="text-muted-foreground">
                        Showing {contacts.from ?? 0}–{contacts.to ?? 0} of {contacts.total} {title.toLowerCase()}
                    </p>
                    <div className="flex gap-1">
                        {contacts.links.map((link, i) =>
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
