import AppLayout from '@/layouts/app-layout';
import { Head } from '@inertiajs/react';
import SalesOrderForm, { type ProductOption, type CustomerOption } from './sales-order-form';

interface Props {
    customers: CustomerOption[];
    products: ProductOption[];
}

export default function SalesOrdersCreate({ customers, products }: Props) {
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Sales Orders', href: '/sales-orders' },
                { title: 'New sales order', href: '/sales-orders/create' },
            ]}
        >
            <Head title="New sales order" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <h1 className="text-2xl font-bold tracking-tight">New sales order</h1>
                <SalesOrderForm customers={customers} products={products} />
            </div>
        </AppLayout>
    );
}
