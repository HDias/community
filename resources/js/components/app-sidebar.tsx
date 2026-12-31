import { Link, usePage } from '@inertiajs/react';
import {
    Briefcase,
    Contact,
    LayoutGrid,
    Shield,
    Users,
    Wallet,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavFooter } from '@/components/nav-footer';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import type { Auth, NavItem } from '@/types';

export function AppSidebar() {
    const { auth, canManageCommunity } = usePage<{
        auth: Auth;
        canManageCommunity: boolean;
    }>().props;

    const mainNavItems: NavItem[] = [
        {
            title: 'Dashboard',
            href: '/dashboard',
            icon: LayoutGrid,
        },
        ...(auth.user.is_admin
            ? [
                  {
                      title: 'Communities',
                      href: '/communities',
                      icon: Users,
                  },
              ]
            : []),
        ...(canManageCommunity
            ? [
                  {
                      title: 'Positions',
                      href: '/positions',
                      icon: Briefcase,
                  },
                  {
                      title: 'Administrations',
                      href: '/administrations',
                      icon: Shield,
                  },
                  {
                      title: 'Members',
                      href: '/members',
                      icon: Contact,
                  },
                  {
                      title: 'Contributions',
                      href: '/contributions',
                      icon: Wallet,
                  },
              ]
            : []),
    ];

    const footerNavItems: NavItem[] = [];

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href="/dashboard" prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={mainNavItems} />
            </SidebarContent>

            <SidebarFooter>
                <NavFooter items={footerNavItems} className="mt-auto" />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
