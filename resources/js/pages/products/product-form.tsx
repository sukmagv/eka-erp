import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Link, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';

export interface CategoryOption {
    id: number;
    name: string;
}

interface Props {
    categories: CategoryOption[];
    product?: {
        id: number;
        sku: string;
        name: string;
        category_id: number | null;
        cost_price: string;
        selling_price: string;
        reorder_level: number;
    };
}

export default function ProductForm({ categories, product }: Props) {
    const isEdit = !!product;
    const { data, setData, post, put, processing, errors } = useForm({
        sku: product?.sku ?? '',
        name: product?.name ?? '',
        category_id: product?.category_id ? String(product.category_id) : '',
        cost_price: product?.cost_price ?? '',
        selling_price: product?.selling_price ?? '',
        reorder_level: product ? String(product.reorder_level) : '10',
        opening_stock: '0',
    });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (isEdit) {
            put(`/products/${product.id}`);
        } else {
            post('/products');
        }
    };

    return (
        <form onSubmit={submit} className="grid max-w-xl gap-5">
            <div className="grid gap-2">
                <Label htmlFor="sku">SKU</Label>
                <Input id="sku" value={data.sku} onChange={(e) => setData('sku', e.target.value)} placeholder="SKU-011" required />
                <InputError message={errors.sku} />
            </div>
            <div className="grid gap-2">
                <Label htmlFor="name">Product name</Label>
                <Input id="name" value={data.name} onChange={(e) => setData('name', e.target.value)} required />
                <InputError message={errors.name} />
            </div>
            <div className="grid gap-2">
                <Label htmlFor="category_id">Category</Label>
                <select
                    id="category_id"
                    value={data.category_id}
                    onChange={(e) => setData('category_id', e.target.value)}
                    className="border-input bg-background h-9 rounded-md border px-3 text-sm"
                >
                    <option value="">— No category —</option>
                    {categories.map((c) => (
                        <option key={c.id} value={c.id}>
                            {c.name}
                        </option>
                    ))}
                </select>
                <InputError message={errors.category_id} />
            </div>
            <div className="grid grid-cols-2 gap-4">
                <div className="grid gap-2">
                    <Label htmlFor="cost_price">Cost price (Rp)</Label>
                    <Input id="cost_price" type="number" min="0" step="any" value={data.cost_price} onChange={(e) => setData('cost_price', e.target.value)} required />
                    <InputError message={errors.cost_price} />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="selling_price">Selling price (Rp)</Label>
                    <Input
                        id="selling_price"
                        type="number"
                        min="0"
                        step="any"
                        value={data.selling_price}
                        onChange={(e) => setData('selling_price', e.target.value)}
                        required
                    />
                    <InputError message={errors.selling_price} />
                </div>
            </div>
            <div className="grid grid-cols-2 gap-4">
                <div className="grid gap-2">
                    <Label htmlFor="reorder_level">Reorder level</Label>
                    <Input id="reorder_level" type="number" min="0" value={data.reorder_level} onChange={(e) => setData('reorder_level', e.target.value)} required />
                    <InputError message={errors.reorder_level} />
                </div>
                {!isEdit && (
                    <div className="grid gap-2">
                        <Label htmlFor="opening_stock">Opening stock</Label>
                        <Input id="opening_stock" type="number" min="0" value={data.opening_stock} onChange={(e) => setData('opening_stock', e.target.value)} />
                        <p className="text-muted-foreground text-xs">Recorded as a stock movement, not a stock column.</p>
                        <InputError message={errors.opening_stock} />
                    </div>
                )}
            </div>
            {isEdit && <p className="text-muted-foreground text-sm">Stock itself is not editable here — it changes only through stock movements (purchase/sales orders, adjustments).</p>}
            <div className="flex gap-2">
                <Button type="submit" disabled={processing}>
                    {isEdit ? 'Save changes' : 'Create product'}
                </Button>
                <Button variant="outline" asChild>
                    <Link href="/products">Cancel</Link>
                </Button>
            </div>
        </form>
    );
}
