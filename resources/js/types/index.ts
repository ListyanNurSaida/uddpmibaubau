import { LucideIcon } from 'lucide-react';

export interface Auth {
    user: User;
    /** Permission efektif pengguna; ['*'] untuk Super Administrator. */
    permissions: string[];
    /** Akun portal rumah sakit (menu internal UDD disembunyikan). */
    is_hospital_user?: boolean;
}

export interface Flash {
    success?: string | null;
    error?: string | null;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavGroup {
    title: string;
    items: NavItem[];
}

export interface NavItem {
    title: string;
    url: string;
    icon?: LucideIcon | null;
    isActive?: boolean;
    /** Permission yang dibutuhkan agar menu tampil (salah satu bila berupa daftar). */
    permission?: string | string[];
}

export interface Option {
    id: number;
    name: string;
    is_active?: boolean;
}

export interface TableSettings {
    options: number[];
    allow_all: boolean;
    max_rows: number;
    /** Bawaan efektif pengguna (preferensi pribadi atau global). */
    default: number;
    global_default: number;
}

export interface AppSettings {
    timezone: string;
    date_format: string;
    udd_name: string;
    udd_short_name: string;
    logo_url: string | null;
}

export interface SharedData {
    name: string;
    quote: { message: string; author: string };
    auth: Auth;
    flash: Flash;
    table: TableSettings;
    app: AppSettings;
    notifications: NotificationSettings | null;
    [key: string]: unknown;
}

export interface NotificationSettings {
    unread: number;
    /** Kunci publik VAPID; null bila Web Push belum dikonfigurasi di server. */
    push_public_key: string | null;
    poll_interval: number;
}

export interface User {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown; // This allows for additional properties...
}
