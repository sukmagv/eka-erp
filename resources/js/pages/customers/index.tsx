import ContactIndex, { type ContactPage } from '@/components/erp/contact-index';

interface Props {
    customers: Omit<ContactPage, 'data'> & {
        data: (Omit<ContactPage['data'][number], 'orders_count'> & { sales_orders_count: number })[];
    };
    filters: { search: string };
    canWrite: boolean;
}

export default function CustomersIndex({ customers, filters, canWrite }: Props) {
    const contacts: ContactPage = {
        ...customers,
        data: customers.data.map((c) => ({ ...c, orders_count: c.sales_orders_count })),
    };

    return (
        <ContactIndex
            title="Customers"
            singular="customer"
            basePath="/customers"
            ordersLabel="Sales orders"
            contacts={contacts}
            filters={filters}
            canWrite={canWrite}
        />
    );
}
