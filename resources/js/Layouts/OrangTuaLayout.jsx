import BottomNav from "@/Components/OrangTua/BottomNav";
import RouteLoadingBar from "@/Components/RouteLoadingBar";
import PageTransition from "@/Components/PageTransition";

import { useEffect, useRef, useState } from "react";
import { Head, Link, usePage, router } from "@inertiajs/react";
import { motion } from "framer-motion";
import axios from "axios";

import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from "@/Components/ui/dropdown-menu";

import { Avatar, AvatarFallback } from "@/Components/ui/avatar";

import { themeVars, initials, useRoleTheme } from "@/lib/ayom-theme";

import { AyomMark } from "@/Layouts/AdminLayout";
import RolePill from "@/Components/Admin/RolePill";

import { Bell, ChevronDown, LogOut, Settings, X } from "lucide-react";

import { NAV_ITEMS } from "@/Components/OrangTua/nav-items";

const NOTIF_POLL_INTERVAL = 15000;

function isActiveRoute(name) {
    try {
        return route().current(name) || route().current(`${name}.*`);
    } catch {
        return false;
    }
}

/* ---------- Jumlah approval pending ---------- */

function usePendingApprovalCount() {
    const [count, setCount] = useState(null);

    useEffect(() => {
        let active = true;

        async function fetchCount() {
            try {
                const { data } = await axios.get(
                    route("orang-tua.approval-center.pending-count"),
                );

                if (active) {
                    setCount(data.count ?? 0);
                }
            } catch {
                // Abaikan galat koneksi.
            }
        }

        fetchCount();

        const interval = setInterval(
            fetchCount,
            NOTIF_POLL_INTERVAL,
        );

        return () => {
            active = false;
            clearInterval(interval);
        };
    }, []);

    return count;
}

/* ---------- Toast notifikasi approval ---------- */

function ApprovalToast({ count }) {
    const previousCount = useRef(null);
    const [visible, setVisible] = useState(false);

    useEffect(() => {
        if (count === null || count === undefined) {
            return;
        }

        if (
            previousCount.current !== null &&
            count > previousCount.current
        ) {
            setVisible(true);
        }

        previousCount.current = count;
    }, [count]);

    useEffect(() => {
        if (!visible) return undefined;

        const timer = setTimeout(() => {
            setVisible(false);
        }, 8000);

        return () => clearTimeout(timer);
    }, [visible]);

    if (!visible) return null;

    return (
        <div
            role="status"
            aria-live="polite"
            className="fixed right-4 top-20 z-50 w-[calc(100%-2rem)] max-w-sm rounded-2xl border border-amber-300 bg-amber-50 p-4 shadow-lg sm:right-6"
        >
            <div className="flex items-start gap-3">
                <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-amber-200 text-amber-900">
                    <Bell className="h-5 w-5" />
                </span>

                <div className="min-w-0 flex-1">
                    <p className="text-sm font-bold text-amber-950">
                        Transaksi menunggu persetujuan
                    </p>

                    <p className="mt-0.5 text-sm text-amber-900">
                        Ada transaksi anggota yang melewati ambang
                        approval.
                    </p>

                    <Link
                        href={route("orang-tua.approval-center")}
                        onClick={() => setVisible(false)}
                        className="mt-2 inline-flex cursor-pointer text-sm font-semibold text-amber-900 underline underline-offset-2 transition-opacity duration-200 hover:opacity-70"
                    >
                        Tinjau sekarang
                    </Link>
                </div>

                <button
                    type="button"
                    onClick={() => setVisible(false)}
                    aria-label="Tutup notifikasi"
                    className="cursor-pointer rounded-full p-1 text-amber-900 transition-colors duration-200 hover:bg-amber-100"
                >
                    <X className="h-4 w-4" />
                </button>
            </div>
        </div>
    );
}

/* ---------- Badge navigasi ---------- */

function NavBadge({ count }) {
    if (!count || count <= 0) return null;

    return (
        <span className="relative z-10 ml-auto flex h-5 min-w-5 items-center justify-center rounded-full bg-rose-500 px-1.5 text-[11px] font-bold text-white shadow-sm">
            {count > 9 ? "9+" : count}
        </span>
    );
}

/* ---------- Sidebar desktop ---------- */

function SidebarBody({
    onNavigate,
    pendingApprovalCount = null,
}) {
    const { pendingTasks = 0, unreadNotifications = 0 } = usePage().props;

    const badgeCounts = {
        approval: pendingApprovalCount,
        tasks: pendingTasks,
        notifications: unreadNotifications,
    };

    return (
        <div className="flex h-full flex-col py-5">
            <div className="flex items-center gap-2.5 px-4 pb-6">
                <AyomMark size={40} />

                <div className="leading-tight">
                    <p className="text-[15px] font-semibold text-[var(--ayom-ink)]">
                        Ayom
                    </p>

                    <p className="text-xs font-semibold uppercase tracking-wide text-[var(--ayom-primary)]">
                        Orang Tua
                    </p>
                </div>
            </div>

            <nav className="relative flex flex-1 flex-col gap-1 px-3">
                {NAV_ITEMS.map((item) => {
                    const Icon = item.icon;
                    const active = isActiveRoute(item.routeName);

                    const badgeCount = item.notifKey
                        ? badgeCounts[item.notifKey]
                        : 0;

                    return (
                        <Link
                            key={item.routeName}
                            href={route(item.routeName)}
                            onClick={onNavigate}
                            className="group relative flex cursor-pointer items-center gap-3 rounded-xl px-3 py-3 text-sm font-medium transition-colors duration-200 hover:bg-black/[0.04]"
                        >
                            {active && (
                                <motion.span
                                    layoutId="ortu-nav-pill"
                                    transition={{
                                        type: "spring",
                                        stiffness: 380,
                                        damping: 32,
                                    }}
                                    className="absolute inset-0 rounded-xl bg-[var(--ayom-primary)] shadow-sm"
                                />
                            )}

                            <Icon
                                className={`relative z-10 h-[18px] w-[18px] shrink-0 ${
                                    active
                                        ? "text-white"
                                        : "text-[var(--ayom-muted)]"
                                }`}
                            />

                            <span
                                className={`relative z-10 ${
                                    active
                                        ? "text-white"
                                        : "text-[var(--ayom-muted)] group-hover:text-[var(--ayom-ink)]"
                                }`}
                            >
                                {item.label}
                            </span>

                            {badgeCount > 0 && (
                                <NavBadge count={badgeCount} />
                            )}
                        </Link>
                    );
                })}
            </nav>

            <div className="mx-3 mt-4 rounded-2xl border border-[var(--ayom-primary-line)] bg-[var(--ayom-primary-soft)] p-3.5">
                <p className="text-sm font-semibold text-[var(--ayom-primary)]">
                    Butuh bantuan?
                </p>

                <p className="mt-1 text-sm leading-relaxed text-slate-600">
                    Pantau limit &amp; setujui transaksi keluarga kapan saja
                    dari sini.
                </p>
            </div>
        </div>
    );
}

/* ---------- Menu profil ---------- */

function ProfileMenu() {
    const { auth } = usePage().props;
    const user = auth?.user;
    const [open, setOpen] = useState(false);

    return (
        <DropdownMenu open={open} onOpenChange={setOpen}>
            <DropdownMenuTrigger
                aria-label="Menu profil"
                className={`flex cursor-pointer items-center gap-2.5 rounded-full py-1 pl-1 pr-2.5 transition-colors duration-200 ${
                    open
                        ? "bg-[var(--ayom-primary-soft)]"
                        : "hover:bg-black/[0.04]"
                }`}
            >
                <Avatar className="h-8 w-8 ring-2 ring-white shadow-sm">
                    <AvatarFallback className="bg-[var(--ayom-primary)] text-xs font-semibold text-white">
                        {initials(user?.name)}
                    </AvatarFallback>
                </Avatar>

                <span className="hidden text-sm font-medium sm:inline">
                    {user?.name}
                </span>

                <ChevronDown
                    className={`hidden h-3.5 w-3.5 text-[var(--ayom-muted)] transition-transform sm:inline ${
                        open ? "rotate-180" : ""
                    }`}
                />
            </DropdownMenuTrigger>

            <DropdownMenuContent align="end" className="w-60">
                <DropdownMenuLabel className="flex items-center gap-3 py-2 font-normal">
                    <Avatar className="h-9 w-9">
                        <AvatarFallback className="bg-[var(--ayom-primary)] text-xs font-semibold text-white">
                            {initials(user?.name)}
                        </AvatarFallback>
                    </Avatar>

                    <div className="flex flex-col gap-0.5">
                        <span className="text-sm font-semibold leading-none text-[var(--ayom-ink)]">
                            {user?.name}
                        </span>

                        <span className="text-xs text-[var(--ayom-muted)]">
                            {user?.email}
                        </span>

                        <RolePill
                            role={user?.role}
                            className="mt-1 w-fit"
                        />
                    </div>
                </DropdownMenuLabel>

                <DropdownMenuSeparator />

                <DropdownMenuItem className="cursor-pointer gap-2">
                    <Settings className="h-4 w-4" />
                    Pengaturan Akun
                </DropdownMenuItem>

                <DropdownMenuSeparator />

                <DropdownMenuItem
                    onClick={() => router.post(route("logout"))}
                    className="cursor-pointer gap-2 text-[var(--ayom-danger)] focus:text-[var(--ayom-danger)]"
                >
                    <LogOut className="h-4 w-4" />
                    Keluar
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

/* ---------- Layout utama ---------- */

export default function OrangTuaLayout({
    children,
    title,
    subtitle,
}) {
    useRoleTheme("orang-tua");

    // Hitung approval sekali saja untuk seluruh layout.
    const pendingApprovalCount = usePendingApprovalCount();

    useEffect(() => {
        // Reset body lock sisa popup Midtrans setelah popup ditutup.
        document.body.style.overflow = "";
        document.body.style.position = "";
        document.body.style.top = "";
        document.body.style.width = "";

        window.scrollTo(0, 0);
    }, []);

    return (
        <div
            style={themeVars}
            className="min-h-screen bg-[var(--ayom-bg)] text-[var(--ayom-ink)]"
        >
            <RouteLoadingBar />

            <ApprovalToast count={pendingApprovalCount} />

            <Head title={title ?? "Orang Tua"} />

            <div
                aria-hidden="true"
                className="pointer-events-none fixed inset-x-0 top-0 -z-10 h-72 overflow-hidden"
            >
                <div className="absolute -left-16 -top-20 h-64 w-64 rounded-full bg-[var(--ayom-primary-soft)] blur-3xl" />

                <div className="absolute right-0 top-0 h-56 w-56 rounded-full bg-[var(--ayom-primary-soft)] opacity-70 blur-3xl" />
            </div>

            <div className="mx-auto flex min-h-screen max-w-[1400px]">
                <aside className="sticky top-0 hidden h-screen w-64 shrink-0 border-r border-[var(--ayom-border)] bg-[var(--ayom-surface)] lg:block">
                    <SidebarBody
                        pendingApprovalCount={pendingApprovalCount}
                    />
                </aside>

                <div className="flex min-h-screen min-w-0 flex-1 flex-col">
                    <header className="sticky top-0 z-20 flex items-center justify-between gap-3 border-b border-[var(--ayom-border)] bg-[var(--ayom-surface)] px-4 py-3 shadow-sm sm:px-6 lg:px-8">
                        <div className="min-w-0">
                            <h1 className="truncate font-serif text-xl leading-tight text-[var(--ayom-ink)] sm:text-2xl">
                                {title}
                            </h1>

                            {subtitle ? (
                                <p className="hidden truncate text-sm text-[var(--ayom-muted)] sm:block">
                                    {subtitle}
                                </p>
                            ) : null}
                        </div>

                        <ProfileMenu />
                    </header>

                    <main className="min-w-0 w-full max-w-full flex-1 overflow-x-hidden px-4 py-5 pb-[calc(6rem+env(safe-area-inset-bottom,0px))] sm:px-6 sm:py-6 lg:px-8 lg:py-8 lg:pb-8">
                        <PageTransition>
                            {children}
                        </PageTransition>
                    </main>
                </div>
            </div>

            <BottomNav
                pendingApprovalCount={pendingApprovalCount}
            />
        </div>
    );
}