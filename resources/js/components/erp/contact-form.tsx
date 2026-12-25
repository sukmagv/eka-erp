import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Link, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';

export interface ContactRecord {
    id: number;
    name: string;
    email: string | null;
    phone: string | null;
    address: string | null;
}

interface Props {
    /** Singular label, e.g. "customer" */
    singular: string;
    /** Base path, e.g. "/customers" */
    basePath: string;
    contact?: ContactRecord;
}

export default function ContactForm({ singular, basePath, contact }: Props) {
    const isEdit = !!contact;
    const { data, setData, post, put, processing, errors } = useForm({
        name: contact?.name ?? '',
        email: contact?.email ?? '',
        phone: contact?.phone ?? '',
        address: contact?.address ?? '',
    });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (isEdit) {
            put(`${basePath}/${contact.id}`);
        } else {
            post(basePath);
        }
    };

    return (
        <form onSubmit={submit} className="grid max-w-xl gap-5">
            <div className="grid gap-2">
                <Label htmlFor="name">Name</Label>
                <Input id="name" value={data.name} onChange={(e) => setData('name', e.target.value)} required />
                <InputError message={errors.name} />
            </div>
            <div className="grid grid-cols-2 gap-4">
                <div className="grid gap-2">
                    <Label htmlFor="email">Email</Label>
                    <Input id="email" type="email" value={data.email} onChange={(e) => setData('email', e.target.value)} placeholder="optional" />
                    <InputError message={errors.email} />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="phone">Phone</Label>
                    <Input id="phone" value={data.phone} onChange={(e) => setData('phone', e.target.value)} placeholder="optional" />
                    <InputError message={errors.phone} />
                </div>
            </div>
            <div className="grid gap-2">
                <Label htmlFor="address">Address</Label>
                <textarea
                    id="address"
                    value={data.address}
                    onChange={(e) => setData('address', e.target.value)}
                    rows={3}
                    placeholder="optional"
                    className="border-input bg-background rounded-md border px-3 py-2 text-sm"
                />
                <InputError message={errors.address} />
            </div>
            <div className="flex gap-2">
                <Button type="submit" disabled={processing}>
                    {isEdit ? 'Save changes' : `Create ${singular}`}
                </Button>
                <Button variant="outline" asChild>
                    <Link href={basePath}>Cancel</Link>
                </Button>
            </div>
        </form>
    );
}
