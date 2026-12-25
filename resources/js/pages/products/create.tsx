import AppLayout from '@/layouts/app-layout';
import { Head } from '@inertiajs/react';
import ProductForm, { type CategoryOption } from './product-form';

export default function ProductsCreate({ categories }: { categories: CategoryOption[] }) {
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Products', href: '/products' },
                { title: 'New product', href: '/products/create' },
            ]}
        >
            <Head title="New product" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <h1 className="text-2xl font-bold tracking-tight">New product</h1>
                <ProductForm categories={categories} />
            </div>
        </AppLayout>
    );
}
