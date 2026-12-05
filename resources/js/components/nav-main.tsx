import { SidebarGroup, SidebarGroupLabel, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { useCan } from '@/hooks/use-can';
import { type NavItem } from '@/types';
import { Link, usePage } from '@inertiajs/react';

export function NavMain({ items = [], label = 'Menu' }: { items: NavItem[]; label?: string }) {
    const page = usePage();
    const can = useCan();
    const visibleItems = items.filter((item) => !item.permission || [item.permission].flat().some((permission) => can(permission)));

    const path = page.url.split('?')[0];
    const matches = (url: string) => path === url || path.startsWith(`${url}/`);
    // Tandai hanya menu dengan URL paling spesifik (mis. /attendance/recap, bukan /attendance).
    const activeUrl = visibleItems
        .map((item) => item.url)
        .filter(matches)
        .sort((a, b) => b.length - a.length)[0];

    if (visibleItems.length === 0) {
        return null;
    }

    return (
        <SidebarGroup className="px-2 py-0">
            <SidebarGroupLabel>{label}</SidebarGroupLabel>
            <SidebarMenu>
                {visibleItems.map((item) => (
                    <SidebarMenuItem key={item.title}>
                        <SidebarMenuButton asChild isActive={item.url === activeUrl}>
                            <Link href={item.url} prefetch>
                                {item.icon && <item.icon />}
                                <span>{item.title}</span>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                ))}
            </SidebarMenu>
        </SidebarGroup>
    );
}
