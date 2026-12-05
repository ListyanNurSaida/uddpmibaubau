import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavItem, type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import {
    ArrowLeftRight,
    BarChart3,
    BellRing,
    BookOpenText,
    Boxes,
    Building2,
    CalendarCheck,
    CalendarOff,
    ChartColumn,
    ClipboardCheck,
    ClipboardList,
    ClipboardPen,
    ClipboardPlus,
    Container,
    Copy,
    Database,
    Droplet,
    FileHeart,
    FileInput,
    FileOutput,
    FileText,
    FlaskConical,
    Gauge,
    Globe,
    HeartHandshake,
    Inbox,
    Landmark,
    LayoutGrid,
    ListTree,
    Mails,
    MessageSquareText,
    Package,
    PackageOpen,
    Palette,
    PenLine,
    Scale,
    Send,
    Settings2,
    ShieldCheck,
    ShoppingCart,
    SlidersHorizontal,
    Target as TargetIcon,
    Thermometer,
    Truck,
    Users,
    Warehouse,
} from 'lucide-react';
import AppLogo from './app-logo';

const mainNavItems: NavItem[] = [
    { title: 'Dashboard', url: '/dashboard', icon: LayoutGrid },
    { title: 'Pusat Laporan', url: '/reports', icon: BarChart3, permission: 'reports.view' },
];

const distributionNavItems: NavItem[] = [
    { title: 'Permintaan Darah', url: '/requests', icon: FileHeart, permission: 'blood-requests.view' },
    { title: 'Pengeluaran Darah', url: '/distributions', icon: Send, permission: 'distributions.view' },
    { title: 'Laporan Pemakaian', url: '/distributions/usage-report', icon: BarChart3, permission: 'distribution-reports.view' },
    { title: 'Laporan Distribusi', url: '/requests/report', icon: Truck, permission: 'distribution-reports.view' },
];

const communicationNavItems: NavItem[] = [
    { title: 'Log Pesan', url: '/communications', icon: MessageSquareText, permission: 'recipient-communications.view' },
    { title: 'Template Pesan', url: '/communications/templates', icon: FileText, permission: 'message-templates.view' },
];

const portalNavItems: NavItem[] = [
    { title: 'Permintaan RS', url: '/portal', icon: FileHeart, permission: 'hospital-portal.view' },
    { title: 'Ajukan Permintaan', url: '/portal/requests/create', icon: ClipboardPlus, permission: 'hospital-portal.create' },
];

const donorNavItems: NavItem[] = [
    { title: 'Data Pendonor', url: '/donors', icon: HeartHandshake, permission: 'donors.view' },
    { title: 'Pengambilan Darah', url: '/donations', icon: Droplet, permission: 'donations.view' },
    { title: 'Laporan Donor', url: '/donors/report', icon: BarChart3, permission: 'donor-reports.view' },
];

const stockNavItems: NavItem[] = [
    { title: 'Laboratorium', url: '/lab', icon: FlaskConical, permission: 'lab-results.view' },
    { title: 'Dashboard Stok', url: '/stock', icon: Gauge, permission: 'blood-stock.view' },
    { title: 'Pengolahan', url: '/stock/processing', icon: Boxes, permission: 'blood-processing.create' },
    { title: 'Daftar Kantong', url: '/stock/components', icon: Package, permission: 'blood-stock.view' },
    { title: 'Kartu Stok', url: '/stock/card', icon: BookOpenText, permission: 'blood-stock.view' },
    { title: 'Penyesuaian', url: '/stock/adjustments', icon: Scale, permission: 'stock-adjustments.view' },
    { title: 'Pengumuman Stok', url: '/stock/announcements', icon: BellRing, permission: 'stock-announcements.view' },
    { title: 'Suhu Penyimpanan', url: '/stock/temperatures', icon: Thermometer, permission: 'blood-stock.view' },
];

const employeeNavItems: NavItem[] = [
    { title: 'Data Pegawai', url: '/employees', icon: Users, permission: 'employees.view' },
    { title: 'Master Kepegawaian', url: '/employees/masters', icon: ListTree, permission: 'employee-masters.view' },
];

const attendanceNavItems: NavItem[] = [
    { title: 'Absen Saya', url: '/attendance', icon: CalendarCheck, permission: 'attendance-self.create' },
    { title: 'Izin & Cuti', url: '/attendance/leave-requests', icon: CalendarOff, permission: ['attendance-self.create', 'leave-requests.view'] },
    {
        title: 'Koreksi Absensi',
        url: '/attendance/corrections',
        icon: ClipboardPen,
        permission: ['attendance-self.create', 'attendance-corrections.view'],
    },
    { title: 'Rekap Absensi', url: '/attendance/recap', icon: ChartColumn, permission: 'attendance.view' },
    { title: 'Pengaturan Absensi', url: '/attendance/settings', icon: Settings2, permission: 'attendance-settings.view' },
];

const settingsNavItems: NavItem[] = [
    {
        title: 'Pusat Pengaturan',
        url: '/settings/hub',
        icon: Settings2,
        permission: ['udd-profile.view', 'system-settings.view', 'api-integrations.view', 'backup-settings.view'],
    },
    { title: 'Pengaturan Umum', url: '/settings/general', icon: SlidersHorizontal, permission: ['udd-profile.view', 'system-settings.view'] },
    {
        title: 'Platform, Ekspor & API',
        url: '/settings/platform',
        icon: ShieldCheck,
        permission: ['system-settings.view', 'api-integrations.view', 'backup-settings.view'],
    },
    { title: 'Parameter Laboratorium', url: '/settings/lab-parameters', icon: FlaskConical, permission: 'lab-settings.view' },
    { title: 'Pengaturan Stok', url: '/settings/stock', icon: Gauge, permission: 'stock-settings.view' },
    { title: 'Pengaturan Skrining', url: '/settings/screening-items', icon: ClipboardList, permission: 'screening-settings.view' },
    { title: 'Master Data', url: '/settings/master-data', icon: Database, permission: 'master-data.view' },
    { title: 'Rumah Sakit & Faskes', url: '/settings/hospitals', icon: Building2, permission: 'hospitals.view' },
    { title: 'Penandatangan', url: '/settings/signatories', icon: PenLine, permission: 'signatories.view' },
    { title: 'Konten Website', url: '/settings/website', icon: Globe, permission: 'website-content.view' },
    { title: 'Gateway WhatsApp/SMS', url: '/settings/messaging', icon: Send, permission: 'messaging-settings.view' },
    { title: 'Penerima Notifikasi', url: '/settings/notifications', icon: BellRing, permission: 'notification-settings.view' },
    { title: 'Persuratan', url: '/settings/letters', icon: Mails, permission: 'letter-settings.view' },
    { title: 'Logistik', url: '/settings/logistics', icon: ClipboardCheck, permission: 'logistic-settings.view' },
];

const letterNavItems: NavItem[] = [
    { title: 'Surat Masuk', url: '/letters/incoming', icon: Inbox, permission: 'incoming-letters.view' },
    { title: 'Disposisi Saya', url: '/letters/dispositions', icon: FileInput },
    { title: 'Surat Keluar', url: '/letters/outgoing', icon: FileOutput, permission: ['outgoing-letters.view', 'outgoing-letters.create'] },
];

const logisticNavItems: NavItem[] = [
    { title: 'Ringkasan Logistik', url: '/logistics', icon: Container, permission: 'logistic-stock.view' },
    { title: 'Permintaan Barang', url: '/logistics/documents?type=issue_request', icon: PackageOpen },
    {
        title: 'Pengadaan & Penerimaan',
        url: '/logistics/documents?type=purchase_request',
        icon: ShoppingCart,
        permission: ['purchase-requests.view', 'purchase-requests.create', 'purchase-orders.view', 'goods-receipts.view'],
    },
    {
        title: 'Transaksi Gudang',
        url: '/logistics/documents?type=transfer',
        icon: ArrowLeftRight,
        permission: ['logistic-transactions.view', 'stock-writeoffs.view', 'stock-opnames.view'],
    },
    { title: 'Saldo & Kartu Stok', url: '/logistics/stock', icon: Boxes, permission: 'logistic-stock.view' },
    { title: 'Register Aset', url: '/logistics/assets', icon: Landmark, permission: 'assets.view' },
    { title: 'Laporan Logistik', url: '/logistics/reports', icon: ChartColumn, permission: 'logistic-stock.view' },
    { title: 'Master Barang & Gudang', url: '/logistics/masters/items', icon: Warehouse, permission: 'logistic-masters.view' },
];

const financeNavItems: NavItem[] = [
    { title: 'Ringkasan Keuangan', url: '/finance', icon: Landmark, permission: 'finance.view' },
    { title: 'Kas & Mutasi', url: '/finance/transactions', icon: Scale, permission: 'finance-transactions.view' },
    { title: 'Tagihan BPPD RS', url: '/finance/invoices', icon: FileText, permission: 'finance-invoices.view' },
    { title: 'Tarif BPPD Komponen', url: '/finance/tariffs', icon: ClipboardList, permission: 'finance-tariffs.view' },
    { title: 'Akun Kas & Bank', url: '/finance/accounts', icon: Building2, permission: 'finance-accounts.view' },
];

const targetActivityNavItems: NavItem[] = [
    { title: 'Dashboard Target', url: '/targets', icon: TargetIcon, permission: 'targets.view' },
    { title: 'Periode Target', url: '/targets/periods', icon: CalendarCheck, permission: 'targets.view' },
    { title: 'Daftar Kegiatan', url: '/activities', icon: ClipboardList, permission: 'activities.view' },
    { title: 'Laporan Realisasi', url: '/activities/report', icon: BarChart3, permission: 'activities.view' },
    { title: 'Studio Publikasi', url: '/publications', icon: Palette, permission: 'publications.view' },
];

const accessNavItems: NavItem[] = [
    { title: 'Role & Permission', url: '/access/roles', icon: ShieldCheck, permission: 'roles.view' },
    { title: 'Salin Hak Akses', url: '/access/copy', icon: Copy, permission: 'access.manage' },
    { title: 'Log Audit Sistem', url: '/audit', icon: FileText, permission: 'audit.view' },
    { title: 'Backup & Pemulihan', url: '/backups', icon: Database, permission: 'backups.view' },
];

export function AppSidebar() {
    const page = usePage<SharedData>();
    const hospitalUser = page.props.auth.is_hospital_user === true;
    const home = hospitalUser ? '/portal' : '/dashboard';

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={home} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent scrollSyncKey={page.url}>
                {hospitalUser ? (
                    <NavMain items={portalNavItems} label="Portal Rumah Sakit" />
                ) : (
                    <>
                        <NavMain items={mainNavItems} label="Utama" />
                        <NavMain items={donorNavItems} label="Pendonor" />
                        <NavMain items={stockNavItems} label="Laboratorium & Stok" />
                        <NavMain items={distributionNavItems} label="Permintaan & Distribusi" />
                        <NavMain items={communicationNavItems} label="Komunikasi Penerima" />
                        <NavMain items={letterNavItems} label="Persuratan" />
                        <NavMain items={logisticNavItems} label="Logistik" />
                        <NavMain items={financeNavItems} label="Keuangan" />
                        <NavMain items={targetActivityNavItems} label="Target & Kegiatan" />
                        <NavMain items={attendanceNavItems} label="Absensi" />
                        <NavMain items={employeeNavItems} label="Kepegawaian" />
                        <NavMain items={accessNavItems} label="Hak Akses" />
                        <NavMain items={settingsNavItems} label="Pengaturan" />
                    </>
                )}
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
