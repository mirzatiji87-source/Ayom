import { Head, router, usePage } from "@inertiajs/react";
import { Check, Crown, X } from "lucide-react";

import AdminLayout from "@/Layouts/AdminLayout";

export default function PlanActivations({ requests = [] }) {
    const { flash } = usePage().props;

    const act = (id, action) =>
        router.put(route(`admin.plan-activations.${action}`, id), {}, {
            preserveScroll: true,
        });

    return (
        <AdminLayout>
            <Head title="Aktivasi Paket" />
            <div className="mx-auto w-full max-w-5xl space-y-5 p-4 sm:p-6">
                <section className="rounded-3xl bg-emerald-800 px-6 py-8 text-white">
                    <p className="flex items-center gap-2 text-sm font-semibold uppercase tracking-wide text-emerald-200">
                        <Crown className="h-5 w-5" /> Aktivasi paket manual
                    </p>
                    <h1 className="mt-2 text-3xl font-extrabold">
                        Permintaan aktivasi paket
                    </h1>
                    <p className="mt-2 text-emerald-100">
                        Masa pilot: pembayaran langganan otomatis belum ada.
                        Setujui hanya setelah pembayaran di luar aplikasi
                        terkonfirmasi. Persetujuan mengaktifkan paket 1 bulan.
                    </p>
                </section>

                {flash?.success && (
                    <p className="rounded-2xl bg-emerald-50 px-4 py-3 font-medium text-emerald-900 ring-1 ring-emerald-200">
                        {flash.success}
                    </p>
                )}

                {requests.length === 0 ? (
                    <p className="rounded-3xl bg-white p-8 text-center text-slate-600 ring-1 ring-slate-200">
                        Tidak ada permintaan aktivasi yang menunggu.
                    </p>
                ) : (
                    requests.map((r) => (
                        <section
                            key={r.id}
                            className="flex flex-wrap items-center gap-4 rounded-3xl bg-white p-6 ring-1 ring-slate-200"
                        >
                            <div className="min-w-0 flex-1">
                                <h2 className="text-lg font-bold text-slate-900">
                                    {r.name}
                                </h2>
                                <p className="text-sm text-slate-600">
                                    Pemilik: {r.owner?.name} ({r.owner?.email})
                                    {" • "}
                                    {r.members_count} anggota
                                    {" • "}Paket sekarang: {r.current_plan}
                                    {" • "}Diminta: {r.plan_requested_at}
                                </p>
                                <p className="mt-1 font-semibold text-emerald-800">
                                    Minta paket {r.requested_label}
                                </p>
                            </div>
                            <div className="flex gap-2">
                                <button
                                    type="button"
                                    onClick={() => act(r.id, "approve")}
                                    className="flex items-center gap-2 rounded-2xl bg-emerald-700 px-4 py-2.5 font-bold text-white hover:bg-emerald-800"
                                >
                                    <Check className="h-5 w-5" /> Setujui 1 bulan
                                </button>
                                <button
                                    type="button"
                                    onClick={() => act(r.id, "reject")}
                                    className="flex items-center gap-2 rounded-2xl bg-rose-50 px-4 py-2.5 font-bold text-rose-700 ring-1 ring-rose-200 hover:bg-rose-100"
                                >
                                    <X className="h-5 w-5" /> Tolak
                                </button>
                            </div>
                        </section>
                    ))
                )}
            </div>
        </AdminLayout>
    );
}
