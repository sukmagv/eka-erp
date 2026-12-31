import AppLayout from '@/layouts/app-layout';
import { Head } from '@inertiajs/react';
import SalesOrderForm, { type ProductOption, type SalesOrderFormData, type CustomerOption } from './sales-order-form';

interface Props {
    customers: CustomerOption[];
    products: ProductOption[];
    salesOrder: SalesOrderFormData;
}

export default function SalesOrdersEdit({ customers, products, salesOrder }: Props) {
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Sales Orders', href: '/sales-orders' },
                { title: salesOrder.code, href: `/sales-orders/${salesOrder.id}` },
                { title: 'Edit', href: `/sales-orders/${salesOrder.id}/edit` },
            ]}
        >
            <Head title={`Edit ${salesOrder.code}`} />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <h1 className="text-2xl font-bold tracking-tight">Edit {salesOrder.code}</h1>
                <SalesOrderForm customers={customers} products={products} salesOrder={salesOrder} />
            </div>
        </AppLayout>
    );
}
