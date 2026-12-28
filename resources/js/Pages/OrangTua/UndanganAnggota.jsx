import { Head, useForm, usePage } from "@inertiajs/react";
import { Mail, UserPlus } from "lucide-react";

import OrangTuaLayout from "@/Layouts/OrangTuaLayout";

export default function UndanganAnggota({ invitations = [], emailVerified }) {
    const { flash, errors } = usePage().props;
    const form = useForm({ name: "", email: "", role: "remaja" });

    const submit = (e) => {
        e.preventDefault();
        form.post(route("orang-tua.undangan.store"), {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    };

    const inputCls =
        "w-full rounded-2xl border border-slate-300 px-4 py-3 focus:border-emerald-600 focus:outline-none";

    return (
        <OrangTuaLayout>
            <Head title="Undangan Anggota" />
            <div className="mx-auto w-full max-w-4xl space-y-5">
                <section className="rounded-3xl bg-emerald-800 px-6 py-8 text-white sm:px-10">
                    <p className="flex items-center gap-2 text-sm font-semibold uppercase tracking-wide text-emerald-200">
                        <UserPlus className="h-5 w-5" /> Undangan anggota
                    </p>
                    <h1 className="mt-2 text-3xl font-extrabold">
                        Undang lansia atau remaja
                    </h1>
                    <p className="mt-2 text-emerald-100">
                        Anggota mengatur kata sandinya sendiri lewat tautan
                        undangan yang berlaku 7 hari. Pengiriman email
                        sungguhan menunggu SMTP produksi, jadi selama pilot
                        teruskan tautannya manual.
                    </p>
                    {!emailVerified && (
                        <p className="mt-3 rounded-2xl bg-white/10 px-4 py-3 text-sm">
                            Email Anda belum terverifikasi. Anda tetap bisa
                            memakai Ayom dan membuat undangan; verifikasi
                            email akan ditegakkan setelah SMTP produksi siap.
                        </p>
                    )}
                </section>

                {flash?.success && (
                    <p className="break-words rounded-2xl bg-emerald-50 px-4 py-3 font-medium text-emerald-900 ring-1 ring-emerald-200">
                        {flash.success}
                    </p>
                )}

                <form
                    onSubmit={submit}
                    className="space-y-4 rounded-3xl bg-white p-6 ring-1 ring-slate-200"
                >
                    <div>
                        <label className="mb-1 block font-semibold">Nama</label>
                        <input
                            className={inputCls}
                            value={form.data.name}
                            onChange={(e) => form.setData("name", e.target.value)}
                            required
                        />
                        {errors?.name && (
                            <p className="mt-1 text-sm text-rose-700">{errors.name}</p>
                        )}
                    </div>
                    <div>
                        <label className="mb-1 block font-semibold">Email</label>
                        <input
                            type="email"
                            className={inputCls}
                            value={form.data.email}
                            onChange={(e) => form.setData("email", e.target.value)}
                            required
                        />
                        {errors?.email && (
                            <p className="mt-1 text-sm text-rose-700">{errors.email}</p>
                        )}
                    </div>
                    <div>
                        <label className="mb-1 block font-semibold">Peran</label>
                        <select
                            className={inputCls}
                            value={form.data.role}
                            onChange={(e) => form.setData("role", e.target.value)}
                        >
                            <option value="remaja">Remaja</option>
                            <option value="lansia">Lansia</option>
                        </select>
                    </div>
                    <button
                        type="submit"
                        disabled={form.processing}
                        className="flex items-center gap-2 rounded-2xl bg-emerald-700 px-5 py-3 font-bold text-white hover:bg-emerald-800 disabled:opacity-60"
                    >
                        <Mail className="h-5 w-5" /> Buat undangan
                    </button>
                </form>

                <section className="rounded-3xl bg-white p-6 ring-1 ring-slate-200">
                    <h2 className="text-lg font-bold">Undangan terakhir</h2>
                    {invitations.length === 0 ? (
                        <p className="mt-2 text-slate-600">Belum ada undangan.</p>
                    ) : (
                        <ul className="mt-3 divide-y divide-slate-100">
                            {invitations.map((inv) => (
                                <li key={inv.id} className="flex justify-between py-2">
                                    <span>
                                        {inv.name} ({inv.email}) — {inv.role}
                                    </span>
                                    <span className="text-sm text-slate-500">
                                        {inv.accepted_at
                                            ? "Sudah diterima"
                                            : `Berlaku sampai ${inv.expires_at?.slice(0, 10)}`}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </OrangTuaLayout>
    );
}
