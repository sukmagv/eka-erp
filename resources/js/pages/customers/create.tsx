import ContactForm from '@/components/erp/contact-form';
import AppLayout from '@/layouts/app-layout';
import { Head } from '@inertiajs/react';

export default function CustomersCreate() {
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Customers', href: '/customers' },
                { title: 'New customer', href: '/customers/create' },
            ]}
        >
            <Head title="New customer" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <h1 className="text-2xl font-bold tracking-tight">New customer</h1>
                <ContactForm singular="customer" basePath="/customers" />
            </div>
        </AppLayout>
    );
}
