import AppLayout from '@/layouts/app-layout';
import { Head } from '@inertiajs/react';
import PurchaseOrderForm, { type ProductOption, type SupplierOption } from './purchase-order-form';

interface Props {
    suppliers: SupplierOption[];
    products: ProductOption[];
}

export default function PurchaseOrdersCreate({ suppliers, products }: Props) {
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Purchase Orders', href: '/purchase-orders' },
                { title: 'New purchase order', href: '/purchase-orders/create' },
            ]}
        >
            <Head title="New purchase order" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <h1 className="text-2xl font-bold tracking-tight">New purchase order</h1>
                <PurchaseOrderForm suppliers={suppliers} products={products} />
            </div>
        </AppLayout>
    );
}
