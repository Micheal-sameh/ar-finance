import { Link, router, usePage } from '@inertiajs/react';
import { useEffect, useLayoutEffect, useRef, useState } from 'react';
import { useConfirm } from '@/Components/ui/ConfirmProvider';
import logo from '../../assets/logo.png';
import logoMark from '../../assets/logo-mark.png';
import { Icon } from './Icon';
import { visibleNavGroups } from './navConfig';
import type { MemberTenants } from './MemberTenantSwitcher';
import type { PlatformShare } from './TenantSwitcher';

function initials(name: string): string {
    return name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part.charAt(0).toUpperCase())
        .join('');
}

export function Sidebar({
    open,
    onClose,
    collapsed,
    onToggleCollapsed,
}: {
    open: boolean;
    onClose: () => void;
    collapsed: boolean;
    onToggleCollapsed: () => void;
}) {
    const [branchOpen, setBranchOpen] = useState(false);
    const [branchQuery, setBranchQuery] = useState('');
    const matchesQuery = (name: string) => name.toLowerCase().includes(branchQuery.trim().toLowerCase());
    const toggleBranchMenu = () => {
        setBranchQuery('');
        setBranchOpen(!branchOpen);
    };
    const branchRef = useRef<HTMLDivElement>(null);

    // The service menu closes on a click anywhere outside it, or on Escape.
    // Capture phase, so an element that stops propagation cannot keep it open.
    useEffect(() => {
        if (!branchOpen) return;

        const closeOnOutsideClick = (event: PointerEvent) => {
            if (!branchRef.current?.contains(event.target as Node)) setBranchOpen(false);
        };
        const closeOnEscape = (event: KeyboardEvent) => {
            if (event.key === 'Escape') setBranchOpen(false);
        };

        document.addEventListener('pointerdown', closeOnOutsideClick, true);
        document.addEventListener('keydown', closeOnEscape);

        return () => {
            document.removeEventListener('pointerdown', closeOnOutsideClick, true);
            document.removeEventListener('keydown', closeOnEscape);
        };
    }, [branchOpen]);

    const navRef = useRef<HTMLElement>(null);
    const { platform, memberTenants, auth, enabledModules } = usePage<{
        enabledModules: string[];
        platform: PlatformShare | null;
        memberTenants: MemberTenants | null;
        auth: { permissions: string[]; user: { name: string; email: string } | null };
    }>().props;
    // Two entirely separate sidebars, switched by whether a Platform Admin
    // is currently impersonating a tenant: viewing "All tenants" (no active
    // tenant) shows only the Platform section; impersonating a tenant (or
    // being an ordinary tenant user, who never has a `platform` share at
    // all) shows only the ordinary tenant-scoped sections.
    const confirm = useConfirm();

    async function handleLogout() {
        if (await confirm('Are you sure you want to log out?', { title: 'Log out', confirmLabel: 'Log out', variant: 'primary' })) {
            router.post(route('logout'));
        }
    }

    const isPlatformAdminViewingAllTenants = Boolean(platform) && !platform?.isImpersonating;
    const visibleGroups = visibleNavGroups(auth.permissions, isPlatformAdminViewingAllTenants, enabledModules);

    // Keep the nav where the user left it across full page loads, then make
    // sure the current page's link is on screen after every navigation.
    useLayoutEffect(() => {
        try {
            const saved = Number(sessionStorage.getItem('af.sidebarScroll'));

            if (navRef.current && saved > 0) {
                navRef.current.scrollTop = saved;
            }
        } catch {
            // storage unavailable: start at the top
        }
    }, []);

    const currentUrl = usePage().url;

    useEffect(() => {
        navRef.current?.querySelector('.nav-item.active')?.scrollIntoView({ block: 'nearest' });
    }, [currentUrl]);

    const activeTenant = platform?.tenants.find((tenant) => tenant.id === platform.activeTenantId);
    const activeMemberTenant = memberTenants?.tenants.find((tenant) => tenant.id === memberTenants.activeTenantId);
    const user = auth.user;

    return (
        <aside className={`sidebar ${open ? 'open' : ''}`} onClick={onClose}>
            <button
                type="button"
                className="sidebar-toggle"
                aria-label={collapsed ? 'Expand sidebar' : 'Collapse sidebar'}
                onClick={(event) => {
                    event.stopPropagation();
                    onToggleCollapsed();
                }}
            >
                <Icon name="chevron" size={14} />
            </button>

            <Link
                href={route(isPlatformAdminViewingAllTenants ? 'platform.dashboard' : 'dashboard')}
                className="brand"
                aria-label="Go to dashboard"
            >
                <div>
                    <img
                        className="brand-logo"
                        src={logo}
                        width={491}
                        height={188}
                        decoding="sync"
                        fetchPriority="high"
                        alt="Avarewase Finance"
                    />
                </div>
                <img className="brand-mark-img" src={logoMark} width={168} height={162} alt="Avarewase Finance" />
            </Link>

            {platform && (
                <div ref={branchRef} className="branch-wrap" onClick={(event) => event.stopPropagation()}>
                    <button type="button" className="branch-switcher" onClick={toggleBranchMenu}>
                        <span className="branch-icon">
                            <Icon name="bank" size={17} />
                        </span>
                        <span>
                            <small>ORGANIZATION</small>
                            <b>{activeTenant ? activeTenant.name : 'All services'}</b>
                        </span>
                        <Icon name="chevron" size={15} />
                    </button>
                    {branchOpen && (
                        <div className="branch-menu">
                            {platform.tenants.length > 6 && (
                                <input
                                    type="search"
                                    className="branch-search"
                                    placeholder="Search…"
                                    aria-label="Search services"
                                    autoFocus
                                    value={branchQuery}
                                    onChange={(event) => setBranchQuery(event.target.value)}
                                />
                            )}
                            {matchesQuery('All services') && (
                            <button
                                type="button"
                                className={!activeTenant ? 'selected' : ''}
                                onClick={() => {
                                    setBranchOpen(false);
                                    router.post(route('platform.stop-impersonating'));
                                }}
                            >
                                All services
                                <span>{!activeTenant && <Icon name="check" size={14} />}</span>
                            </button>
                            )}
                            {platform.tenants.filter((tenant) => matchesQuery(tenant.name)).map((tenant) => (
                                <button
                                    type="button"
                                    key={tenant.id}
                                    className={activeTenant?.id === tenant.id ? 'selected' : ''}
                                    onClick={() => {
                                        setBranchOpen(false);
                                        router.post(route('platform.switch-tenant', tenant.id));
                                    }}
                                >
                                    {tenant.name}
                                    <span>{activeTenant?.id === tenant.id && <Icon name="check" size={14} />}</span>
                                </button>
                            ))}
                        </div>
                    )}
                </div>
            )}

            {!platform && memberTenants && (
                <div ref={branchRef} className="branch-wrap" onClick={(event) => event.stopPropagation()}>
                    <button type="button" className="branch-switcher" onClick={toggleBranchMenu}>
                        <span className="branch-icon">
                            <Icon name="bank" size={17} />
                        </span>
                        <span>
                            <small>SERVICE</small>
                            <b>{activeMemberTenant?.name ?? 'Select service'}</b>
                        </span>
                        <Icon name="chevron" size={15} />
                    </button>
                    {branchOpen && (
                        <div className="branch-menu">
                            {memberTenants.tenants.length > 6 && (
                                <input
                                    type="search"
                                    className="branch-search"
                                    placeholder="Search…"
                                    aria-label="Search services"
                                    autoFocus
                                    value={branchQuery}
                                    onChange={(event) => setBranchQuery(event.target.value)}
                                />
                            )}
                            {memberTenants.tenants.filter((tenant) => matchesQuery(tenant.name)).map((tenant) => (
                                <button
                                    type="button"
                                    key={tenant.id}
                                    className={tenant.id === memberTenants.activeTenantId ? 'selected' : ''}
                                    onClick={() => {
                                        setBranchOpen(false);
                                        router.post(route('tenant.switch', tenant.id));
                                    }}
                                >
                                    {tenant.name}
                                    <span>{tenant.id === memberTenants.activeTenantId && <Icon name="check" size={14} />}</span>
                                </button>
                            ))}
                        </div>
                    )}
                </div>
            )}

            <nav
                ref={navRef}
                onScroll={(event) => {
                    try {
                        sessionStorage.setItem('af.sidebarScroll', String(event.currentTarget.scrollTop));
                    } catch {
                        // storage unavailable: scroll position just isn't remembered
                    }
                }}
            >
                {visibleGroups.map((group) => (
                    <div key={group.label}>
                        <div className="nav-group">{group.label.toUpperCase()}</div>
                        {group.items.map((item) => (
                            <Link
                                key={item.routeName}
                                href={route(item.routeName)}
                                title={item.label}
                                className={`nav-item ${route().current(item.routeName) ? 'active' : ''}`}
                            >
                                <item.icon size={18} strokeWidth={1.8} />
                                <span>{item.label}</span>
                            </Link>
                        ))}
                    </div>
                ))}
            </nav>

            {user && (
                <div className="sidebar-user">
                    <div className="avatar">{initials(user.name)}</div>
                    <div>
                        <b>{user.name}</b>
                        <small>{user.email}</small>
                    </div>
                    <button type="button" aria-label="Log out" onClick={handleLogout}>
                        <Icon name="logout" size={17} />
                    </button>
                </div>
            )}
        </aside>
    );
}
