import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatRupiah } from '@/lib/format';
import { Link, useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { FormEvent } from 'react';

export interface CustomerOption {
    id: number;
    name: string;
}

export interface ProductOption {
    id: number;
    sku: string;
    name: string;
    selling_price: string;
    current_stock: number;
}

export interface SalesOrderFormData {
    id: number;
    code: string;
    customer_id: number;
    order_date: string | null;
    notes: string | null;
    items: { product_id: number; quantity: number; unit_price: string }[];
}

interface LineItem {
    [key: string]: string;
    product_id: string;
    quantity: string;
    unit_price: string;
}

interface Props {
    customers: CustomerOption[];
    products: ProductOption[];
    salesOrder?: SalesOrderFormData;
}

const selectClass = 'border-input bg-background h-9 w-full rounded-md border px-3 text-sm';

export default function SalesOrderForm({ customers, products, salesOrder }: Props) {
    const isEdit = !!salesOrder;
    const today = new Date().toLocaleDateString('en-CA'); // YYYY-MM-DD, local time

    const { data, setData, post, put, processing, errors } = useForm({
        customer_id: salesOrder ? String(salesOrder.customer_id) : '',
        order_date: salesOrder?.order_date ?? today,
        notes: salesOrder?.notes ?? '',
        items: (salesOrder?.items.length
            ? salesOrder.items.map((item) => ({
                  product_id: String(item.product_id),
                  quantity: String(item.quantity),
                  unit_price: String(Number(item.unit_price)),
              }))
            : [{ product_id: '', quantity: '1', unit_price: '' }]) as LineItem[],
    });

    const setItem = (index: number, patch: Partial<Pick<LineItem, 'product_id' | 'quantity' | 'unit_price'>>) => {
        setData(
            'items',
            data.items.map((item, i) => (i === index ? { ...item, ...patch } : item)),
        );
    };

    const chooseProduct = (index: number, productId: string) => {
        const product = products.find((p) => String(p.id) === productId);
        // Default the unit price to the product's selling price; still editable.
        setItem(index, { product_id: productId, unit_price: product ? String(Number(product.selling_price)) : '' });
    };

    const addItem = () => setData('items', [...data.items, { product_id: '', quantity: '1', unit_price: '' }]);
    const removeItem = (index: number) =>
        setData(
            'items',
            data.items.filter((_, i) => i !== index),
        );

    const subtotal = (item: LineItem) => (Number(item.quantity) || 0) * (Number(item.unit_price) || 0);
    const total = data.items.reduce((sum, item) => sum + subtotal(item), 0);
    const chosenElsewhere = (index: number) => new Set(data.items.filter((_, i) => i !== index).map((item) => item.product_id));

    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (isEdit) {
            put(`/sales-orders/${salesOrder.id}`);
        } else {
            post('/sales-orders');
        }
    };

    const itemError = (index: number, field: keyof LineItem) => (errors as Record<string, string | undefined>)[`items.${index}.${field}`];

    return (
        <form onSubmit={submit} className="grid max-w-3xl gap-5">
            <div className="grid gap-4 sm:grid-cols-2">
                <div className="grid gap-2">
                    <Label htmlFor="customer_id">Customer</Label>
                    <select
                        id="customer_id"
                        value={data.customer_id}
                        onChange={(e) => setData('customer_id', e.target.value)}
                        className={selectClass}
                        required
                    >
                        <option value="">— Choose customer —</option>
                        {customers.map((customer) => (
                            <option key={customer.id} value={customer.id}>
                                {customer.name}
                            </option>
                        ))}
                    </select>
                    <InputError message={errors.customer_id} />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="order_date">Order date</Label>
                    <Input id="order_date" type="date" value={data.order_date} onChange={(e) => setData('order_date', e.target.value)} required />
                    <InputError message={errors.order_date} />
                </div>
            </div>

            <div className="grid gap-2">
                <Label>Line items</Label>
                <div className="overflow-x-auto rounded-xl border bg-white shadow-sm dark:bg-neutral-900">
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="border-b bg-neutral-50 text-left dark:bg-neutral-800">
                                <th className="px-3 py-2 font-semibold">Product</th>
                                <th className="w-24 px-3 py-2 font-semibold">Qty</th>
                                <th className="w-40 px-3 py-2 font-semibold">Unit price (Rp)</th>
                                <th className="w-36 px-3 py-2 text-right font-semibold">Subtotal</th>
                                <th className="w-12 px-3 py-2" />
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {data.items.map((item, index) => (
                                <tr key={index}>
                                    <td className="px-3 py-2 align-top">
                                        <select
                                            value={item.product_id}
                                            onChange={(e) => chooseProduct(index, e.target.value)}
                                            className={selectClass}
                                            required
                                            aria-label={`Product for line ${index + 1}`}
                                        >
                                            <option value="">— Choose product —</option>
                                            {products.map((product) => (
                                                <option key={product.id} value={product.id} disabled={chosenElsewhere(index).has(String(product.id))}>
                                                    {product.sku} — {product.name} (stock {product.current_stock})
                                                </option>
                                            ))}
                                        </select>
                                        {(() => {
                                            const product = products.find((p) => String(p.id) === item.product_id);
                                            if (!product) return null;
                                            const over = (Number(item.quantity) || 0) > product.current_stock;
                                            return (
                                                <p className={`mt-1 text-xs ${over ? 'font-medium text-amber-700' : 'text-muted-foreground'}`}>
                                                    Current stock: {product.current_stock}
                                                    {over &&
                                                        ' — quantity exceeds stock. The draft can still be saved; confirming will be blocked until stock is enough (session 9).'}
                                                </p>
                                            );
                                        })()}
                                        <InputError message={itemError(index, 'product_id')} />
                                    </td>
                                    <td className="px-3 py-2 align-top">
                                        <Input
                                            type="number"
                                            min="1"
                                            step="1"
                                            value={item.quantity}
                                            onChange={(e) => setItem(index, { quantity: e.target.value })}
                                            required
                                            aria-label={`Quantity for line ${index + 1}`}
                                        />
                                        <InputError message={itemError(index, 'quantity')} />
                                    </td>
                                    <td className="px-3 py-2 align-top">
                                        <Input
                                            type="number"
                                            min="0"
                                            step="any"
                                            value={item.unit_price}
                                            onChange={(e) => setItem(index, { unit_price: e.target.value })}
                                            required
                                            aria-label={`Unit price for line ${index + 1}`}
                                        />
                                        <InputError message={itemError(index, 'unit_price')} />
                                    </td>
                                    <td className="px-3 py-2 text-right align-top font-medium">{formatRupiah(subtotal(item))}</td>
                                    <td className="px-3 py-2 align-top">
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            onClick={() => removeItem(index)}
                                            disabled={data.items.length === 1}
                                            aria-label={`Remove line ${index + 1}`}
                                        >
                                            <Trash2 className="size-4 text-red-600" />
                                        </Button>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                        <tfoot>
                            <tr className="border-t bg-neutral-50 dark:bg-neutral-800">
                                <td colSpan={3} className="px-3 py-2 text-right font-semibold">
                                    Total
                                </td>
                                <td className="px-3 py-2 text-right font-bold">{formatRupiah(total)}</td>
                                <td />
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <InputError message={errors.items} />
                <div>
                    <Button type="button" variant="outline" size="sm" onClick={addItem}>
                        <Plus className="size-4" /> Add item
                    </Button>
                </div>
                <p className="text-muted-foreground text-xs">
                    Unit price defaults to the product's selling price and can be adjusted. Each product appears once — increase its quantity instead of
                    adding it twice. Stock is shown as a hint only: a draft may exceed it, overselling is blocked at confirmation. The total is
                    recalculated on the server when saved.
                </p>
            </div>

            <div className="grid gap-2">
                <Label htmlFor="notes">Notes (optional)</Label>
                <textarea
                    id="notes"
                    value={data.notes}
                    onChange={(e) => setData('notes', e.target.value)}
                    rows={3}
                    className="border-input bg-background rounded-md border px-3 py-2 text-sm"
                    placeholder="e.g. Customer asked for delivery on Friday"
                />
                <InputError message={errors.notes} />
            </div>

            <p className="text-muted-foreground text-sm">
                {isEdit
                    ? 'Saving keeps this order as a draft — stock does not move yet.'
                    : 'The order is saved as a draft with an auto-generated code (SO-YYYY-NNN). Stock moves only when it is confirmed (session 9).'}
            </p>

            <div className="flex gap-2">
                <Button type="submit" disabled={processing}>
                    {isEdit ? 'Save changes' : 'Create draft sales order'}
                </Button>
                <Button variant="outline" asChild>
                    <Link href={isEdit ? `/sales-orders/${salesOrder.id}` : '/sales-orders'}>Cancel</Link>
                </Button>
            </div>
        </form>
    );
}
