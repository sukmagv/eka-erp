import ContactForm, { type ContactRecord } from '@/components/erp/contact-form';
import AppLayout from '@/layouts/app-layout';
import { Head } from '@inertiajs/react';

export default function CustomersEdit({ customer }: { customer: ContactRecord }) {
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Customers', href: '/customers' },
                { title: `Edit ${customer.name}`, href: `/customers/${customer.id}/edit` },
            ]}
        >
            <Head title={`Edit ${customer.name}`} />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <h1 className="text-2xl font-bold tracking-tight">Edit {customer.name}</h1>
                <ContactForm singular="customer" basePath="/customers" contact={customer} />
            </div>
        </AppLayout>
    );
}
