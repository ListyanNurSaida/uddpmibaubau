import { Checkbox } from '@/components/ui/checkbox';
import { cn } from '@/lib/utils';

export interface PermissionMatrixGroup {
    group: string;
    resources: Array<{ key: string; label: string; actions: string[] }>;
}

interface PermissionMatrixProps {
    matrix: PermissionMatrixGroup[];
    actions: Record<string, string>;
    value: string[];
    onChange?: (value: string[]) => void;
    /** Permission yang sudah didapat dari role (ditampilkan terkunci). */
    inherited?: string[];
    disabled?: boolean;
}

/**
 * Matriks hak akses: baris = modul, kolom = aksi (view/create/.../manage).
 */
export default function PermissionMatrix({ matrix, actions, value, onChange, inherited = [], disabled = false }: PermissionMatrixProps) {
    const actionKeys = Object.keys(actions);
    const selected = new Set(value);

    const toggle = (permission: string, checked: boolean) => {
        const next = new Set(selected);

        if (checked) {
            next.add(permission);
        } else {
            next.delete(permission);
        }

        onChange?.(Array.from(next).sort());
    };

    const toggleResource = (resource: string, resourceActions: string[], checked: boolean) => {
        const next = new Set(selected);
        resourceActions.forEach((action) => (checked ? next.add(`${resource}.${action}`) : next.delete(`${resource}.${action}`)));
        onChange?.(Array.from(next).sort());
    };

    return (
        <div className="overflow-x-auto rounded-xl border">
            <table className="w-full text-sm">
                <thead className="bg-muted/50">
                    <tr>
                        <th scope="col" className="px-4 py-3 text-left font-medium">
                            Modul
                        </th>
                        {actionKeys.map((action) => (
                            <th key={action} scope="col" className="px-2 py-3 text-center font-medium whitespace-nowrap">
                                {actions[action]}
                            </th>
                        ))}
                    </tr>
                </thead>
                {matrix.map((group) => (
                    <tbody key={group.group}>
                        <tr className="border-t">
                            <th
                                colSpan={actionKeys.length + 1}
                                scope="colgroup"
                                className="bg-muted/20 text-muted-foreground px-4 py-2 text-left text-xs font-semibold tracking-wide uppercase"
                            >
                                {group.group}
                            </th>
                        </tr>
                        {group.resources.map((resource) => {
                            const allChecked = resource.actions.every((action) => selected.has(`${resource.key}.${action}`));

                            return (
                                <tr key={resource.key} className="hover:bg-muted/30 border-t">
                                    <th scope="row" className="px-4 py-2.5 text-left font-normal">
                                        <label className="flex items-center gap-2">
                                            <Checkbox
                                                checked={allChecked}
                                                disabled={disabled}
                                                onCheckedChange={(checked) => toggleResource(resource.key, resource.actions, checked === true)}
                                                aria-label={`Pilih semua aksi ${resource.label}`}
                                            />
                                            {resource.label}
                                        </label>
                                    </th>
                                    {actionKeys.map((action) => {
                                        const permission = `${resource.key}.${action}`;
                                        const available = resource.actions.includes(action);
                                        const isInherited = inherited.includes(permission);

                                        return (
                                            <td key={action} className="px-2 py-2.5 text-center">
                                                {available ? (
                                                    <Checkbox
                                                        checked={selected.has(permission) || isInherited}
                                                        disabled={disabled || isInherited}
                                                        onCheckedChange={(checked) => toggle(permission, checked === true)}
                                                        aria-label={`${resource.label}: ${actions[action]}`}
                                                        title={isInherited ? 'Didapat dari role' : permission}
                                                        className={cn(isInherited && 'opacity-60')}
                                                    />
                                                ) : (
                                                    <span className="text-muted-foreground/40" aria-hidden="true">
                                                        —
                                                    </span>
                                                )}
                                            </td>
                                        );
                                    })}
                                </tr>
                            );
                        })}
                    </tbody>
                ))}
            </table>
        </div>
    );
}
