import ContactIndex, { type ContactPage } from '@/components/erp/contact-index';

interface Props {
    suppliers: Omit<ContactPage, 'data'> & {
        data: (Omit<ContactPage['data'][number], 'orders_count'> & { purchase_orders_count: number })[];
    };
    filters: { search: string };
    canWrite: boolean;
}

export default function SuppliersIndex({ suppliers, filters, canWrite }: Props) {
    const contacts: ContactPage = {
        ...suppliers,
        data: suppliers.data.map((c) => ({ ...c, orders_count: c.purchase_orders_count })),
    };

    return (
        <ContactIndex
            title="Suppliers"
            singular="supplier"
            basePath="/suppliers"
            ordersLabel="Purchase orders"
            contacts={contacts}
            filters={filters}
            canWrite={canWrite}
        />
    );
}
