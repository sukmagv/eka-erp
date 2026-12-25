import ContactForm, { type ContactRecord } from '@/components/erp/contact-form';
import AppLayout from '@/layouts/app-layout';
import { Head } from '@inertiajs/react';

export default function SuppliersEdit({ supplier }: { supplier: ContactRecord }) {
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Suppliers', href: '/suppliers' },
                { title: `Edit ${supplier.name}`, href: `/suppliers/${supplier.id}/edit` },
            ]}
        >
            <Head title={`Edit ${supplier.name}`} />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <h1 className="text-2xl font-bold tracking-tight">Edit {supplier.name}</h1>
                <ContactForm singular="supplier" basePath="/suppliers" contact={supplier} />
            </div>
        </AppLayout>
    );
}
