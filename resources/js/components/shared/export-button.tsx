import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Download, FileSpreadsheet, FileText, Printer } from 'lucide-react';

interface ExportButtonProps {
    /** URL ekspor (route server). Query filter aktif ditambahkan otomatis agar hasil sama dengan tampilan. */
    href: string;
    query?: Record<string, string | number | undefined>;
    formats?: Array<'xlsx' | 'pdf' | 'csv' | 'print'>;
    onPrint?: () => void;
}

const labels = {
    xlsx: { label: 'Excel (.xlsx)', icon: FileSpreadsheet },
    pdf: { label: 'PDF (.pdf)', icon: FileText },
    csv: { label: 'CSV', icon: FileText },
    print: { label: 'Cetak', icon: Printer },
};

export default function ExportButton({ href, query = {}, formats = ['xlsx', 'pdf', 'csv'], onPrint }: ExportButtonProps) {
    const buildUrl = (format: string) => {
        const params = new URLSearchParams();

        Object.entries({ ...query, format }).forEach(([key, value]) => {
            if (value !== undefined && value !== '') {
                params.set(key, String(value));
            }
        });

        return `${href}?${params.toString()}`;
    };

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button variant="outline" className="print:hidden">
                    <Download />
                    Ekspor
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                {formats.map((format) => {
                    const Icon = labels[format].icon;

                    if (format === 'print' && onPrint) {
                        return (
                            <DropdownMenuItem key={format} onClick={onPrint}>
                                <Icon className="size-4" />
                                {labels[format].label}
                            </DropdownMenuItem>
                        );
                    }

                    return (
                        <DropdownMenuItem key={format} asChild>
                            <a href={buildUrl(format)} target={format === 'print' ? '_blank' : undefined} rel="noopener">
                                <Icon className="size-4" />
                                {labels[format].label}
                            </a>
                        </DropdownMenuItem>
                    );
                })}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
