import AppLayout from '@/layouts/app-layout';
import { Head } from '@inertiajs/react';
import PurchaseOrderForm, { type ProductOption, type PurchaseOrderFormData, type SupplierOption } from './purchase-order-form';

interface Props {
    suppliers: SupplierOption[];
    products: ProductOption[];
    purchaseOrder: PurchaseOrderFormData;
}

export default function PurchaseOrdersEdit({ suppliers, products, purchaseOrder }: Props) {
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Purchase Orders', href: '/purchase-orders' },
                { title: purchaseOrder.code, href: `/purchase-orders/${purchaseOrder.id}` },
                { title: 'Edit', href: `/purchase-orders/${purchaseOrder.id}/edit` },
            ]}
        >
            <Head title={`Edit ${purchaseOrder.code}`} />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <h1 className="text-2xl font-bold tracking-tight">Edit {purchaseOrder.code}</h1>
                <PurchaseOrderForm suppliers={suppliers} products={products} purchaseOrder={purchaseOrder} />
            </div>
        </AppLayout>
    );
}
