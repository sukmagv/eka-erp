import AppLayout from '@/layouts/app-layout';
import { Head } from '@inertiajs/react';
import ProductForm, { type CategoryOption } from './product-form';

interface Props {
    categories: CategoryOption[];
    product: {
        id: number;
        sku: string;
        name: string;
        category_id: number | null;
        cost_price: string;
        selling_price: string;
        reorder_level: number;
    };
}

export default function ProductsEdit({ categories, product }: Props) {
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Products', href: '/products' },
                { title: `Edit ${product.sku}`, href: `/products/${product.id}/edit` },
            ]}
        >
            <Head title={`Edit ${product.sku}`} />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <h1 className="text-2xl font-bold tracking-tight">Edit {product.name}</h1>
                <ProductForm categories={categories} product={product} />
            </div>
        </AppLayout>
    );
}
