import { Button } from '@/components/ui/button';
import { Download } from 'lucide-react';

/**
 * CSV export for an index page (session 11). A plain anchor (not an
 * Inertia visit) so the browser downloads the file; the current
 * search/status filters ride along as query params, so the export
 * contains exactly what the filtered list shows. Exporting is
 * read-only, so viewers see this button too.
 */
export default function ExportCsvButton({ basePath, filters }: { basePath: string; filters: Record<string, string> }) {
    const params = new URLSearchParams(Object.entries(filters).filter(([, value]) => value !== ''));
    const query = params.toString();
    const href = `${basePath}/export${query ? `?${query}` : ''}`;

    return (
        <Button variant="outline" asChild>
            <a href={href}>
                <Download className="size-4" /> Export CSV
            </a>
        </Button>
    );
}
