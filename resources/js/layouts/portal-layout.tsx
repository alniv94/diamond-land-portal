import { useState, useEffect } from 'react';
import type { ReactNode, CSSProperties } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import * as Dialog from '@radix-ui/react-dialog';
import { LayoutDashboard, Building2, ReceiptText, FileText, Wallet, LifeBuoy, UserRound, Bell, Moon, Sun, LogOut, Search, Menu, X, ArrowUpRight, Gem } from 'lucide-react';
import { useAppearance } from '@/hooks/use-appearance';
import type { Shared } from '@/types/portal';
import PortalLoading from '@/components/portal-loading';

const nav = [
    { name: 'Overview', url: '/', icon: LayoutDashboard },
    { name: 'My units', url: '/units', icon: Building2 },
    { name: 'Billings', url: '/billings', icon: ReceiptText },
    { name: 'Statements', url: '/statements', icon: FileText },
    { name: 'Payments', url: '/payments', icon: Wallet },
    { name: 'Support tickets', url: '/tickets', icon: LifeBuoy },
];

export default function PortalLayout({ title, children }: { title: string; children: ReactNode }) {
    const { props, url } = usePage<Shared>();
    const { owner, brand, unread_count, status } = props;
    const [drawer, setDrawer] = useState(false);
    const [query, setQuery] = useState('');
    const { appearance, updateAppearance } = useAppearance();
    const [loading, setLoading] = useState(false);
    const brandStyle = { '--brand-primary': brand.primary, '--brand-secondary': brand.secondary } as CSSProperties;
    const pathname = url.split('?')[0];
    const isActive = (href: string) => href === '/' ? pathname === '/' : pathname === href || pathname.startsWith(href + '/');
    const closeDrawer = () => setDrawer(false);

    useEffect(() => {
        const start = router.on('start', event => {
            if (event.detail.visit.method === 'post' && /\/tickets\/\d+\/replies\/?$/.test(event.detail.visit.url.pathname)) return;
            setLoading(true);
        });
        const finish = router.on('finish', () => setLoading(false));
        return () => { start(); finish(); };
    }, []);

    useEffect(() => { setDrawer(false); }, [url]);

    return (
        <div className="app" style={brandStyle}>
            <Head title={title} />
            <a className="skip" href="#main">Skip to content</a>
            <Dialog.Root open={drawer} onOpenChange={setDrawer}>
                <Dialog.Portal>
                    <Dialog.Overlay className="drawer-backdrop" />
                    <Dialog.Content asChild aria-modal="true" aria-describedby={undefined}>
                        <aside className="sidebar" style={brandStyle}>
                            <Dialog.Title className="sr-only">Main navigation</Dialog.Title>
                            <div className="sidebar-header">
                                <Link href="/" className="wordmark" onClick={closeDrawer}>
                                    <span className="brand-mark"><Gem size={26} /></span>
                                    <span>DIAMOND LAND<small>UNIT OWNER PORTAL</small></span>
                                </Link>
                                <Dialog.Close asChild>
                                    <button type="button" className="icon-button close-drawer" aria-label="Close navigation"><X size={20} /></button>
                                </Dialog.Close>
                            </div>
                            <p className="nav-label">YOUR HOME, CONNECTED</p>
                            <nav aria-label="Main navigation">
                                {nav.map(item => (
                                    <Link key={item.url} href={item.url} onClick={closeDrawer} aria-current={isActive(item.url) ? 'page' : undefined} className={'nav-item ' + (isActive(item.url) ? 'active' : '')}>
                                        <item.icon size={19} />{item.name}
                                    </Link>
                                ))}
                            </nav>
                            <div className="sidebar-help">
                                <LifeBuoy size={23} />
                                <h3>Here to help.</h3>
                                <p>Connect with your property management team.</p>
                                <Link href="/tickets/create" onClick={closeDrawer}>Send a request <ArrowUpRight size={16} /></Link>
                            </div>
                            <Link className="nav-item" href="/help" onClick={closeDrawer}><FileText size={18} />Portal guide</Link>
                            <Link className="owner-chip" href="/profile" onClick={closeDrawer}>
                                <span>{owner?.display_name?.slice(0, 1)}</span>
                                <div><strong>{owner?.display_name}</strong><small>Owner #{owner?.id}</small></div>
                                <UserRound size={18} />
                            </Link>
                        </aside>
                    </Dialog.Content>
                </Dialog.Portal>
                <div className="workspace">
                    <header className="topbar">
                        <div className="topbar-title">
                            <Dialog.Trigger asChild>
                                <button type="button" className="icon-button" aria-label="Open navigation"><Menu /></button>
                            </Dialog.Trigger>
                            <span>Owner services <span className="muted">/ {title}</span></span>
                        </div>
                        <div className="topbar-actions">
                            <form className="global-search" onSubmit={event => { event.preventDefault(); router.get('/search', { q: query }); }}>
                                <Search size={16} />
                                <input aria-label="Search units, bills and tickets" placeholder="Search your account" value={query} onChange={event => setQuery(event.target.value)} />
                            </form>
                            <button className="icon-button" aria-label={'Switch to ' + (appearance === 'dark' ? 'light' : 'dark') + ' mode'} onClick={() => updateAppearance(appearance === 'dark' ? 'light' : 'dark')}>
                                {appearance === 'dark' ? <Sun size={19} /> : <Moon size={19} />}
                            </button>
                            <Link className="icon-button notification-bell" aria-label={'Notifications, ' + unread_count + ' unread'} href="/notifications"><Bell size={19} />{unread_count > 0 && <span>{unread_count}</span>}</Link>
                            <button className="icon-button" aria-label="Sign out" onClick={() => router.post('/logout')}><LogOut size={18} /></button>
                        </div>
                    </header>
                    <main id="main" tabIndex={-1} aria-busy={loading}>
                        {loading && <PortalLoading />}
                        {status && <div role="status" className="flash">{status}</div>}
                        {children}
                    </main>
                    <footer className="app-footer"><span>Diamond Land · A little closer to home.</span><Link href="/profile">Your privacy & account</Link></footer>
                </div>
                <nav className="bottom-nav" aria-label="Mobile navigation">
                    {[nav[0], nav[1], nav[2], nav[5]].map(item => (
                        <Link href={item.url} key={item.url} aria-current={isActive(item.url) ? 'page' : undefined}><item.icon size={20} /><span>{item.name}</span></Link>
                    ))}
                </nav>
            </Dialog.Root>
        </div>
    );
}
