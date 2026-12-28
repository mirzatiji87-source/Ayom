import { Head, Link, router, usePage } from "@inertiajs/react";
import { Bell, CheckCheck, ShieldAlert, Snowflake } from "lucide-react";

import OrangTuaLayout from "@/Layouts/OrangTuaLayout";
import {
    EmptyState,
    FlashMessage,
    Hero,
    Panel,
    btnOutline,
} from "@/Components/OrangTua/ui";

export default function Notifikasi({ notifications = [] }) {
    const { flash } = usePage().props;

    return (
        <OrangTuaLayout>
            <Head title="Notifikasi" />
            <div className="mx-auto w-full max-w-4xl space-y-6">
                <Hero>
                    <p className="text-sm font-semibold uppercase tracking-wide text-emerald-200">
                        Notifikasi
                    </p>
                    <h1 className="mt-2 text-3xl font-extrabold text-white">
                        Kabar dari keluarga Anda
                    </h1>
                    <p className="mt-2 text-emerald-100">
                        Permintaan persetujuan dan tombol darurat muncul di
                        sini. Ini notifikasi di dalam Ayom, bukan WhatsApp
                        atau SMS.
                    </p>
                </Hero>

                {flash?.success && <FlashMessage>{flash.success}</FlashMessage>}

                <div className="flex justify-end">
                    <button
                        type="button"
                        className={btnOutline}
                        onClick={() =>
                            router.put(
                                route("orang-tua.notifikasi.read-all"),
                                {},
                                { preserveScroll: true },
                            )
                        }
                    >
                        <CheckCheck className="h-4 w-4" />
                        Tandai semua sudah dibaca
                    </button>
                </div>

                {notifications.length === 0 ? (
                    <Panel className="py-6">
                        <EmptyState icon={Bell}>
                            Belum ada notifikasi.
                        </EmptyState>
                    </Panel>
                ) : (
                    <div className="space-y-3">
                        {notifications.map((item) => {
                            const data = item.data ?? {};
                            const Icon =
                                data.kind === "wallet_frozen"
                                    ? Snowflake
                                    : ShieldAlert;
                            return (
                                <Panel
                                    key={item.id}
                                    className={`py-5 ${item.read_at ? "opacity-75" : "ring-2 ring-amber-300"}`}
                                >
                                    <div className="flex items-start gap-3">
                                        <Icon className="mt-1 h-6 w-6 shrink-0 text-amber-700" />
                                        <div className="min-w-0">
                                            <p className="font-bold text-slate-900">
                                                {data.title ?? "Notifikasi"}
                                                {!item.read_at && (
                                                    <span className="ml-2 rounded-full bg-rose-100 px-2 py-0.5 text-xs font-bold text-rose-800">
                                                        Baru
                                                    </span>
                                                )}
                                            </p>
                                            <p className="mt-1 leading-6 text-slate-700">
                                                {data.message}
                                            </p>
                                            {data.risk_flag && (
                                                <p className="mt-2 rounded-xl bg-rose-50 px-3 py-2 text-sm font-semibold text-rose-800 ring-1 ring-rose-200">
                                                    Ditandai tidak biasa:{" "}
                                                    {data.risk_reason}
                                                </p>
                                            )}
                                            <p className="mt-2 text-xs text-slate-500">
                                                {item.created_at}
                                            </p>
                                            {data.url && (
                                                <Link
                                                    href={data.url}
                                                    className="mt-2 inline-block font-semibold text-emerald-800 underline"
                                                >
                                                    Buka halaman terkait
                                                </Link>
                                            )}
                                        </div>
                                    </div>
                                </Panel>
                            );
                        })}
                    </div>
                )}
            </div>
        </OrangTuaLayout>
    );
}
