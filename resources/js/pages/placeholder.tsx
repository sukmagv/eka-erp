import AppLayout from '@/layouts/app-layout';
import { Head } from '@inertiajs/react';
import { Hammer } from 'lucide-react';

export default function Placeholder({ title, session }: { title: string; session: string }) {
    return (
        <AppLayout breadcrumbs={[{ title, href: '#' }]}>
            <Head title={title} />
            <div className="flex flex-1 flex-col items-center justify-center gap-3 p-8 text-center">
                <Hammer className="size-10 text-emerald-700" />
                <h1 className="text-2xl font-bold">{title}</h1>
                <p className="text-muted-foreground max-w-md text-sm">
                    Tabel dan model untuk bagian ini sudah dibuat dan terisi data demo. UI-nya dibangun di <strong>{session}</strong> — lihat roadmap di
                    README.
                </p>
                <span className="rounded-full bg-amber-100 px-3 py-1 text-xs font-semibold text-amber-800">Coming soon — placeholder</span>
            </div>
        </AppLayout>
    );
}
