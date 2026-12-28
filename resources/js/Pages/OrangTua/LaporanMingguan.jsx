import { Head, Link } from "@inertiajs/react";
import { BarChart3, Crown, PiggyBank, ShieldAlert } from "lucide-react";

import OrangTuaLayout from "@/Layouts/OrangTuaLayout";
import { formatRupiah } from "@/lib/ayom-theme";

function Stat({ label, value }) {
    return (
        <div className="rounded-3xl bg-white p-5 ring-1 ring-slate-200">
            <p className="text-sm font-medium text-slate-500">{label}</p>
            <p className="mt-1 text-2xl font-extrabold text-slate-900">{value}</p>
        </div>
    );
}

export default function LaporanMingguan({ locked, report }) {
    return (
        <OrangTuaLayout>
            <Head title="Laporan Mingguan" />
            <div className="mx-auto w-full max-w-5xl space-y-5">
                <section className="rounded-3xl bg-emerald-800 px-6 py-8 text-white sm:px-10">
                    <p className="flex items-center gap-2 text-sm font-semibold uppercase tracking-wide text-emerald-200">
                        <BarChart3 className="h-5 w-5" /> Laporan keluarga
                    </p>
                    <h1 className="mt-2 text-3xl font-extrabold">
                        Ringkasan 7 hari terakhir
                    </h1>
                    {report && (
                        <p className="mt-2 text-emerald-100">
                            Periode {report.period_from} sampai{" "}
                            {report.period_to}
                        </p>
                    )}
                </section>

                {locked ? (
                    <section className="rounded-3xl bg-white p-8 text-center ring-1 ring-slate-200">
                        <Crown className="mx-auto h-10 w-10 text-emerald-700" />
                        <h2 className="mt-3 text-2xl font-bold text-slate-900">
                            Laporan mingguan ada di paket Keluarga
                        </h2>
                        <p className="mx-auto mt-2 max-w-xl text-slate-600">
                            Paket Gratis tetap mendapat perlindungan dasar
                            lengkap. Naik ke paket Keluarga untuk ringkasan
                            belanja per anggota dan kategori, persetujuan,
                            peringatan risiko, tagihan, misi, dan progres
                            tabungan remaja.
                        </p>
                        <Link
                            href={route("orang-tua.paket.index")}
                            className="mt-5 inline-block rounded-2xl bg-emerald-700 px-5 py-3 font-bold text-white hover:bg-emerald-800"
                        >
                            Lihat paket keluarga
                        </Link>
                    </section>
                ) : (
                    <>
                        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                            <Stat
                                label="Total belanja"
                                value={formatRupiah(report.total_expense)}
                            />
                            <Stat
                                label="Tagihan terbayar"
                                value={`${report.bills_paid_count} (${formatRupiah(report.bills_paid_total)})`}
                            />
                            <Stat
                                label="Persetujuan"
                                value={`${report.approvals_approved} disetujui, ${report.approvals_rejected} ditolak`}
                            />
                            <Stat
                                label="Misi selesai"
                                value={report.tasks_completed}
                            />
                        </div>

                        {report.risk_warnings > 0 && (
                            <p className="flex items-center gap-2 rounded-2xl bg-amber-50 px-4 py-3 font-medium text-amber-900 ring-1 ring-amber-200">
                                <ShieldAlert className="h-5 w-5" />
                                {report.risk_warnings} transaksi ditandai tidak
                                biasa minggu ini. Periksa Approval Center.
                            </p>
                        )}

                        <section className="rounded-3xl bg-white p-6 ring-1 ring-slate-200">
                            <h2 className="text-lg font-bold">Per anggota</h2>
                            {report.per_member.length === 0 ? (
                                <p className="mt-2 text-slate-600">
                                    Belum ada belanja/tagihan selesai minggu ini.
                                </p>
                            ) : (
                                <ul className="mt-3 divide-y divide-slate-100">
                                    {report.per_member.map((m, i) => (
                                        <li
                                            key={i}
                                            className="flex justify-between py-2"
                                        >
                                            <span>
                                                {m.name} ({m.role}) — {m.count}{" "}
                                                transaksi
                                            </span>
                                            <strong>
                                                {formatRupiah(m.total)}
                                            </strong>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>

                        <section className="rounded-3xl bg-white p-6 ring-1 ring-slate-200">
                            <h2 className="text-lg font-bold">Per kategori</h2>
                            {report.per_category.length === 0 ? (
                                <p className="mt-2 text-slate-600">
                                    Belum ada belanja berkategori minggu ini.
                                </p>
                            ) : (
                                <ul className="mt-3 divide-y divide-slate-100">
                                    {report.per_category.map((c) => (
                                        <li
                                            key={c.category}
                                            className="flex justify-between py-2 capitalize"
                                        >
                                            <span>
                                                {c.category} — {c.count} transaksi
                                            </span>
                                            <strong>
                                                {formatRupiah(c.total)}
                                            </strong>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>

                        <section className="rounded-3xl bg-white p-6 ring-1 ring-slate-200">
                            <h2 className="flex items-center gap-2 text-lg font-bold">
                                <PiggyBank className="h-5 w-5 text-emerald-700" />
                                Target tabungan remaja
                            </h2>
                            {report.savings_goals.length === 0 ? (
                                <p className="mt-2 text-slate-600">
                                    Belum ada target tabungan.
                                </p>
                            ) : (
                                <ul className="mt-3 space-y-3">
                                    {report.savings_goals.map((g) => (
                                        <li key={g.id}>
                                            <div className="flex justify-between text-sm">
                                                <span>
                                                    {g.title} — {g.user?.name}
                                                </span>
                                                <strong>
                                                    {formatRupiah(g.saved_amount)}{" "}
                                                    /{" "}
                                                    {formatRupiah(g.target_amount)}
                                                </strong>
                                            </div>
                                            <div className="mt-1 h-2.5 rounded-full bg-slate-100">
                                                <div
                                                    className="h-2.5 rounded-full bg-emerald-600"
                                                    style={{
                                                        width: `${g.progress_percent}%`,
                                                    }}
                                                />
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>
                    </>
                )}
            </div>
        </OrangTuaLayout>
    );
}
