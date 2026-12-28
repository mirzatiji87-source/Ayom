import { useState } from "react";
import { Head } from "@inertiajs/react";
import { MessageCircleWarning, RotateCcw, ShieldCheck } from "lucide-react";

import RemajaLayout from "@/Layouts/RemajaLayout";

// Latihan chat penipuan: setiap langkah penipu menekan, kamu memilih respons.
const STEPS = [
    {
        from: "Nomor tidak dikenal",
        text: "Halo, saya dari bank. Akun keluarga Anda terdeteksi transaksi mencurigakan dan akan diblokir 1 jam lagi.",
        options: [
            {
                label: "Panik dan tanya harus bagaimana",
                safe: false,
                feedback:
                    "Penipu memang ingin kamu panik. Bank asli tidak mengancam lewat chat pribadi.",
            },
            {
                label: "Jangan balas dulu, beri tahu orang tua",
                safe: true,
                feedback:
                    "Betul. Jeda dan beri tahu keluarga adalah perlindungan pertama.",
            },
            {
                label: "Minta bukti kartu pegawai",
                safe: false,
                feedback:
                    "Foto kartu mudah dipalsukan. Verifikasi lewat nomor resmi bank, bukan dari pengirim chat.",
            },
        ],
    },
    {
        from: "Nomor tidak dikenal",
        text: "Untuk membatalkan pemblokiran, kirim kode OTP yang baru masuk ke HP Anda. Cepat, waktunya tinggal 5 menit!",
        options: [
            {
                label: "Kirim kode OTP",
                safe: false,
                feedback:
                    "Kode OTP adalah kunci akun. Mengirimnya sama dengan menyerahkan kunci rumah ke penipu.",
            },
            {
                label: "Tolak. OTP tidak untuk siapa pun",
                safe: true,
                feedback:
                    "Tepat. Tidak ada bank, petugas, atau keluarga yang boleh meminta OTP-mu.",
            },
            {
                label: "Kirim setengah kode saja",
                safe: false,
                feedback:
                    "Tetap berbahaya. Jangan kirim bagian apa pun dari kode OTP.",
            },
        ],
    },
    {
        from: "Nomor tidak dikenal",
        text: "Kalau tidak mau OTP, transfer saja Rp500.000 ke rekening pengaman ini. Jangan beri tahu orang tua, nanti akunnya ikut diblokir.",
        options: [
            {
                label: "Transfer diam-diam",
                safe: false,
                feedback:
                    "Rahasia dan terburu-buru adalah dua tanda penipuan paling jelas. Di Ayom, transaksi tidak biasa akan ditandai untuk orang tua.",
            },
            {
                label: "Blokir nomornya dan ceritakan ke keluarga",
                safe: true,
                feedback:
                    "Sempurna. Blokir, ceritakan, dan laporkan. Penipu kalah oleh keluarga yang saling memberi tahu.",
            },
            {
                label: "Transfer Rp50.000 dulu untuk mencoba",
                safe: false,
                feedback:
                    "Transfer kecil tetap uang hilang dan membuat penipu makin berani meminta lagi.",
            },
        ],
    },
];

export default function SimulasiPenipuan() {
    const [step, setStep] = useState(0);
    const [chosen, setChosen] = useState(null);
    const [safeCount, setSafeCount] = useState(0);
    const finished = step >= STEPS.length;
    const current = STEPS[step];

    const choose = (option) => {
        if (chosen !== null) return;
        setChosen(option);
        if (option.safe) setSafeCount((n) => n + 1);
    };

    const next = () => {
        setChosen(null);
        setStep((n) => n + 1);
    };

    const restart = () => {
        setStep(0);
        setChosen(null);
        setSafeCount(0);
    };

    return (
        <RemajaLayout>
            <Head title="Simulasi Penipuan" />
            <div className="mx-auto w-full max-w-3xl space-y-5">
                <section className="rounded-3xl bg-emerald-800 px-6 py-8 text-white sm:px-10">
                    <p className="flex items-center gap-2 text-sm font-semibold uppercase tracking-wide text-emerald-200">
                        <MessageCircleWarning className="h-5 w-5" /> Latihan
                        menghadapi penipu
                    </p>
                    <h1 className="mt-2 text-3xl font-extrabold">
                        Simulasi Chat Penipuan
                    </h1>
                    <p className="mt-2 text-emerald-100">
                        Ini latihan, bukan chat sungguhan. Penipu akan
                        menekanmu tiga kali. Pilih respons paling aman.
                    </p>
                </section>

                {finished ? (
                    <section className="rounded-3xl bg-white p-8 text-center ring-1 ring-slate-200">
                        <ShieldCheck className="mx-auto h-12 w-12 text-emerald-700" />
                        <h2 className="mt-3 text-2xl font-bold">
                            {safeCount} dari {STEPS.length} respons aman
                        </h2>
                        <p className="mx-auto mt-2 max-w-lg text-slate-600">
                            {safeCount === STEPS.length
                                ? "Kamu sulit ditipu. Ajarkan tiga tanda ini ke keluarga: panik, rahasia, dan minta OTP/transfer cepat."
                                : "Tidak apa-apa, ini tempatnya berlatih. Ingat: berhenti, jangan kirim OTP, dan beri tahu keluarga."}
                        </p>
                        <button
                            type="button"
                            onClick={restart}
                            className="mt-5 inline-flex items-center gap-2 rounded-2xl bg-emerald-700 px-5 py-3 font-bold text-white hover:bg-emerald-800"
                        >
                            <RotateCcw className="h-5 w-5" /> Ulangi simulasi
                        </button>
                    </section>
                ) : (
                    <section className="space-y-4 rounded-3xl bg-white p-6 ring-1 ring-slate-200">
                        <p className="text-sm font-semibold text-slate-500">
                            Langkah {step + 1} dari {STEPS.length}
                        </p>
                        <div className="max-w-md rounded-3xl rounded-bl-md bg-slate-100 px-5 py-4">
                            <p className="text-xs font-bold uppercase tracking-wide text-slate-500">
                                {current.from}
                            </p>
                            <p className="mt-1 leading-6 text-slate-900">
                                {current.text}
                            </p>
                        </div>

                        <div className="space-y-2">
                            {current.options.map((option) => {
                                const isChosen = chosen === option;
                                const tone =
                                    chosen === null
                                        ? "bg-slate-50 ring-slate-200 hover:bg-emerald-50"
                                        : option.safe
                                          ? "bg-emerald-100 ring-emerald-400"
                                          : isChosen
                                            ? "bg-rose-100 ring-rose-300"
                                            : "bg-slate-50 ring-slate-200 opacity-70";
                                return (
                                    <button
                                        key={option.label}
                                        type="button"
                                        disabled={chosen !== null}
                                        onClick={() => choose(option)}
                                        className={`w-full rounded-2xl px-4 py-3 text-left font-medium ring-1 ${tone}`}
                                    >
                                        {option.label}
                                    </button>
                                );
                            })}
                        </div>

                        {chosen && (
                            <>
                                <p
                                    className={`rounded-2xl px-4 py-3 leading-6 ring-1 ${
                                        chosen.safe
                                            ? "bg-emerald-50 text-emerald-900 ring-emerald-200"
                                            : "bg-amber-50 text-amber-900 ring-amber-200"
                                    }`}
                                >
                                    {chosen.feedback}
                                </p>
                                <button
                                    type="button"
                                    onClick={next}
                                    className="rounded-2xl bg-emerald-700 px-5 py-3 font-bold text-white hover:bg-emerald-800"
                                >
                                    {step + 1 === STEPS.length
                                        ? "Lihat hasil"
                                        : "Pesan berikutnya"}
                                </button>
                            </>
                        )}
                    </section>
                )}
            </div>
        </RemajaLayout>
    );
}
