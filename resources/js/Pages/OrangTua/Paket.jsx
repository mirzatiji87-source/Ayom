import { Head, router, useForm, usePage } from "@inertiajs/react";
import { BadgeCheck, Check, Clock3, ShieldCheck, Trash2, Users } from "lucide-react";

import OrangTuaLayout from "@/Layouts/OrangTuaLayout";
import {
    FlashMessage,
    Hero,
    Panel,
    btnOutline,
    btnPrimary,
    inputCls,
} from "@/Components/OrangTua/ui";
import { formatRupiah } from "@/lib/ayom-theme";

const PLANS = [
    {
        key: "gratis",
        name: "Gratis",
        price: 0,
        tagline: "Perlindungan dasar untuk mulai",
        features: [
            "Maksimal 3 anggota keluarga",
            "Persetujuan transaksi besar",
            "Limit pengeluaran dasar",
            "Maksimal 3 tagihan aktif dan 3 misi aktif",
            "Peringatan anti-penipuan dan tombol darurat",
            "Maksimal 3 kontak tepercaya",
            "Navigasi suara untuk lansia",
        ],
    },
    {
        key: "keluarga",
        name: "Keluarga",
        price: 29000,
        tagline: "Paket utama keluarga tiga generasi",
        features: [
            "Maksimal 6 anggota keluarga",
            "Tagihan dan misi tanpa batas",
            "Kontak tepercaya tanpa batas",
            "Guardian View lengkap",
            "Riwayat transaksi 2 tahun",
            "Laporan keluarga mingguan",
            "Ekspor laporan (rencana pengembangan)",
        ],
    },
    {
        key: "plus",
        name: "Keluarga Plus",
        price: 49000,
        tagline: "Untuk keluarga besar dan pendampingan lebih",
        features: [
            "Maksimal 12 anggota keluarga",
            "Semua fitur paket Keluarga",
            "Orang tua pendamping (rencana pengembangan)",
            "Laporan bulanan mendalam (rencana pengembangan)",
            "Kelas literasi keluarga (layanan, rencana)",
            "Prioritas bantuan saat ada transaksi mencurigakan",
        ],
    },
];

const USAGE_LABELS = {
    members: "Anggota keluarga",
    bills: "Tagihan aktif",
    tasks: "Misi aktif",
    trusted_contacts: "Kontak tepercaya",
};

export default function Paket({
    currentPlan,
    isTrial,
    trialEndsAt,
    planExpiresAt,
    requestedPlan,
    usage = {},
    limits = {},
    trustedContacts = [],
}) {
    const { flash } = usePage().props;
    const contactForm = useForm({ name: "", phone: "", note: "" });

    const requestActivation = (plan) => {
        router.post(
            route("orang-tua.paket.request-activation"),
            { plan },
            { preserveScroll: true },
        );
    };

    const addContact = (e) => {
        e.preventDefault();
        contactForm.post(route("trusted-contacts.store"), {
            preserveScroll: true,
            onSuccess: () => contactForm.reset(),
        });
    };

    return (
        <OrangTuaLayout>
            <Head title="Paket Keluarga" />
            <div className="mx-auto w-full max-w-6xl space-y-6">
                <Hero>
                    <p className="text-sm font-semibold uppercase tracking-wide text-emerald-200">
                        Paket langganan
                    </p>
                    <h1 className="mt-2 text-3xl font-extrabold text-white">
                        Satu langganan, tiga generasi terlindungi
                    </h1>
                    <p className="mt-2 max-w-2xl text-emerald-100">
                        Fitur keselamatan dasar gratis untuk semua. Paket
                        berbayar menambah kapasitas keluarga, bukan rasa aman.
                    </p>
                </Hero>

                {flash?.success && <FlashMessage>{flash.success}</FlashMessage>}
                {flash?.error && (
                    <FlashMessage type="error">{flash.error}</FlashMessage>
                )}

                <Panel className="py-6">
                    <div className="flex flex-wrap items-center gap-3">
                        <ShieldCheck className="h-6 w-6 text-emerald-700" />
                        <p className="text-base text-slate-800">
                            Paket keluarga Anda saat ini:{" "}
                            <strong>
                                {PLANS.find((p) => p.key === currentPlan)?.name ??
                                    currentPlan}
                            </strong>
                            {isTrial && trialEndsAt
                                ? ` (masa percobaan sampai ${trialEndsAt})`
                                : ""}
                            {!isTrial && planExpiresAt
                                ? ` (berlaku sampai ${planExpiresAt}, masa tenggang 7 hari)`
                                : ""}
                        </p>
                    </div>
                    <div className="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        {Object.keys(USAGE_LABELS).map((key) => (
                            <div
                                key={key}
                                className="rounded-2xl bg-slate-50 p-4 ring-1 ring-slate-200"
                            >
                                <p className="text-sm text-slate-500">
                                    {USAGE_LABELS[key]}
                                </p>
                                <p className="mt-1 text-xl font-bold text-slate-900">
                                    {usage[key] ?? 0}
                                    <span className="text-sm font-semibold text-slate-500">
                                        {" "}
                                        / {limits[key] ?? "tanpa batas"}
                                    </span>
                                </p>
                            </div>
                        ))}
                    </div>
                    <p className="mt-4 flex items-start gap-2 text-sm leading-6 text-slate-600">
                        <Clock3 className="mt-0.5 h-4 w-4 shrink-0" />
                        Turun paket tidak mengunci saldo dan tidak menghapus
                        data. Anggota dan fitur yang sudah ada tetap bisa
                        dilihat, hanya penambahan baru yang mengikuti batas
                        paket.
                    </p>
                </Panel>

                <div className="grid gap-5 lg:grid-cols-3">
                    {PLANS.map((plan) => {
                        const active = plan.key === currentPlan;
                        const requested = plan.key === requestedPlan;
                        return (
                            <Panel
                                key={plan.key}
                                className={`py-6 ${active ? "ring-2 ring-emerald-600" : ""}`}
                            >
                                <div className="flex items-center justify-between gap-2">
                                    <h2 className="text-xl font-extrabold text-slate-900">
                                        {plan.name}
                                    </h2>
                                    {active && (
                                        <span className="inline-flex items-center gap-1 rounded-full bg-emerald-100 px-3 py-1 text-xs font-bold text-emerald-900">
                                            <BadgeCheck className="h-4 w-4" />
                                            Aktif
                                        </span>
                                    )}
                                </div>
                                <p className="mt-1 text-sm text-slate-500">
                                    {plan.tagline}
                                </p>
                                <p className="mt-4 text-3xl font-extrabold text-slate-900">
                                    {plan.price === 0
                                        ? "Rp0"
                                        : formatRupiah(plan.price)}
                                    <span className="text-sm font-semibold text-slate-500">
                                        /bulan per keluarga
                                    </span>
                                </p>
                                <ul className="mt-4 space-y-2">
                                    {plan.features.map((feature) => (
                                        <li
                                            key={feature}
                                            className="flex items-start gap-2 text-sm leading-6 text-slate-700"
                                        >
                                            <Check className="mt-1 h-4 w-4 shrink-0 text-emerald-700" />
                                            {feature}
                                        </li>
                                    ))}
                                </ul>
                                {plan.key !== "gratis" && !active && (
                                    <button
                                        type="button"
                                        disabled={requested}
                                        onClick={() =>
                                            requestActivation(plan.key)
                                        }
                                        className={`${btnPrimary} mt-5 w-full disabled:opacity-60`}
                                    >
                                        {requested
                                            ? "Permintaan aktivasi tercatat"
                                            : `Minta aktivasi ${plan.name}`}
                                    </button>
                                )}
                            </Panel>
                        );
                    })}
                </div>

                <Panel className="py-6">
                    <p className="text-sm leading-6 text-slate-600">
                        Pembayaran langganan otomatis belum tersedia. Tombol
                        aktivasi di atas mencatat permintaan untuk dikonfirmasi
                        manual oleh tim Ayom pada masa pilot. Belum ada uang
                        yang ditagih dari aplikasi ini.
                    </p>
                </Panel>

                <Panel className="py-6">
                    <h2 className="flex items-center gap-2 text-xl font-extrabold text-slate-900">
                        <Users className="h-6 w-6 text-emerald-700" />
                        Kontak tepercaya
                    </h2>
                    <p className="mt-1 text-sm leading-6 text-slate-600">
                        Orang atau tempat yang dikenal keluarga. Transaksi
                        yang menyebut kontak tepercaya tidak ditandai sebagai
                        kategori baru yang mencurigakan.
                    </p>

                    {trustedContacts.length > 0 && (
                        <ul className="mt-4 space-y-2">
                            {trustedContacts.map((contact) => (
                                <li
                                    key={contact.id}
                                    className="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-200"
                                >
                                    <div>
                                        <p className="font-semibold text-slate-900">
                                            {contact.name}
                                        </p>
                                        <p className="text-sm text-slate-500">
                                            {[contact.phone, contact.note]
                                                .filter(Boolean)
                                                .join(" · ")}
                                        </p>
                                    </div>
                                    <button
                                        type="button"
                                        className={btnOutline}
                                        onClick={() =>
                                            router.delete(
                                                route(
                                                    "trusted-contacts.destroy",
                                                    contact.id,
                                                ),
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        <Trash2 className="h-4 w-4" />
                                        Hapus
                                    </button>
                                </li>
                            ))}
                        </ul>
                    )}

                    <form
                        onSubmit={addContact}
                        className="mt-5 grid gap-3 sm:grid-cols-3"
                    >
                        <input
                            className={inputCls}
                            placeholder="Nama kontak, mis. Toko Bu Sari"
                            value={contactForm.data.name}
                            onChange={(e) =>
                                contactForm.setData("name", e.target.value)
                            }
                            required
                        />
                        <input
                            className={inputCls}
                            placeholder="Nomor HP (opsional)"
                            value={contactForm.data.phone}
                            onChange={(e) =>
                                contactForm.setData("phone", e.target.value)
                            }
                        />
                        <button
                            type="submit"
                            disabled={contactForm.processing}
                            className={btnPrimary}
                        >
                            Tambah kontak
                        </button>
                        {contactForm.errors.name && (
                            <p className="text-sm font-semibold text-rose-700 sm:col-span-3">
                                {contactForm.errors.name}
                            </p>
                        )}
                    </form>
                </Panel>
            </div>
        </OrangTuaLayout>
    );
}
