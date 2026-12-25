import ContactForm from '@/components/erp/contact-form';
import AppLayout from '@/layouts/app-layout';
import { Head } from '@inertiajs/react';

export default function SuppliersCreate() {
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Suppliers', href: '/suppliers' },
                { title: 'New supplier', href: '/suppliers/create' },
            ]}
        >
            <Head title="New supplier" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <h1 className="text-2xl font-bold tracking-tight">New supplier</h1>
                <ContactForm singular="supplier" basePath="/suppliers" />
            </div>
        </AppLayout>
    );
}
