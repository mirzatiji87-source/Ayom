import { useState } from "react";
import { Head } from "@inertiajs/react";
import { CheckCircle2, RotateCcw, ShieldCheck, XCircle } from "lucide-react";

import RemajaLayout from "@/Layouts/RemajaLayout";

const QUESTIONS = [
    {
        question:
            "Ada chat mengaku dari bank: \"Akun Anda akan diblokir hari ini. Kirim kode OTP sekarang.\" Apa yang kamu lakukan?",
        options: [
            "Kirim kode OTP supaya akun tidak diblokir",
            "Jangan kirim. Bank tidak pernah meminta OTP. Beri tahu orang tua",
            "Balas dengan kode OTP palsu",
        ],
        answer: 1,
        explanation:
            "Kode OTP adalah kunci akunmu. Siapa pun yang memintanya, termasuk yang mengaku bank, adalah penipu.",
    },
    {
        question:
            "Kamu menang undian yang tidak pernah kamu ikuti, tapi harus transfer biaya admin dulu. Itu tanda apa?",
        options: [
            "Hadiah sungguhan, segera transfer",
            "Penipuan hadiah. Hadiah asli tidak meminta bayar dulu",
            "Kesempatan langka, pinjam uang teman",
        ],
        answer: 1,
        explanation:
            "Modus hadiah palsu selalu meminta uang di depan. Kalau tidak pernah ikut undian, tidak mungkin menang.",
    },
    {
        question:
            "Seseorang mengaku temanmu dengan nomor baru dan minta transfer cepat, melarang memberi tahu siapa pun. Langkah paling aman?",
        options: [
            "Transfer cepat sebelum dia marah",
            "Hubungi temanmu lewat nomor lama atau tanya keluarga dulu",
            "Transfer setengah dulu",
        ],
        answer: 1,
        explanation:
            "Penipu suka terburu-buru dan rahasia. Verifikasi lewat jalur yang sudah kamu kenal.",
    },
    {
        question:
            "Di Ayom, transaksi yang tidak biasa akan ditandai dan menunggu persetujuan orang tua. Kenapa?",
        options: [
            "Supaya belanja jadi lambat",
            "Supaya keluarga bisa memeriksa sebelum uang keluar",
            "Supaya saldo bertambah",
        ],
        answer: 1,
        explanation:
            "Jeda untuk memeriksa adalah perlindungan. Penipu takut pada jeda.",
    },
    {
        question:
            "Nenekmu ditelepon orang yang mengaku cucunya kecelakaan dan minta transfer sekarang juga. Saranmu?",
        options: [
            "Segera transfer, ini darurat",
            "Tutup telepon, hubungi cucu dan keluarga lewat nomor yang dikenal",
            "Minta penelpon mengirim foto KTP",
        ],
        answer: 1,
        explanation:
            "Modus keluarga kecelakaan memanfaatkan panik. Selalu verifikasi lewat nomor yang sudah dikenal keluarga.",
    },
];

export default function KuisAntiPenipuan() {
    const [answers, setAnswers] = useState({});
    const answered = Object.keys(answers).length;
    const score = QUESTIONS.filter(
        (q, i) => answers[i] === q.answer,
    ).length;
    const finished = answered === QUESTIONS.length;

    return (
        <RemajaLayout>
            <Head title="Kuis Anti-Penipuan" />
            <div className="mx-auto w-full max-w-3xl space-y-5">
                <section className="rounded-3xl bg-emerald-800 px-6 py-8 text-white sm:px-10">
                    <p className="flex items-center gap-2 text-sm font-semibold uppercase tracking-wide text-emerald-200">
                        <ShieldCheck className="h-5 w-5" />
                        Edukasi remaja
                    </p>
                    <h1 className="mt-2 text-3xl font-extrabold">
                        Kuis Anti-Penipuan
                    </h1>
                    <p className="mt-2 text-emerald-100">
                        Latihan menghadapi penipuan palsu supaya siap
                        menghadapi yang asli. Lanjutkan ke Simulasi Penipuan
                        dan Target Tabungan di menu.
                    </p>
                    <p className="mt-4 font-bold">
                        Skor: {score} dari {QUESTIONS.length}
                        {finished
                            ? score === QUESTIONS.length
                                ? " — sempurna, kamu sulit ditipu!"
                                : " — baca penjelasan yang salah, lalu coba lagi."
                            : ""}
                    </p>
                </section>

                {QUESTIONS.map((q, qi) => {
                    const chosen = answers[qi];
                    return (
                        <section
                            key={qi}
                            className="rounded-3xl bg-white p-6 ring-1 ring-slate-200"
                        >
                            <h2 className="text-lg font-bold text-slate-900">
                                {qi + 1}. {q.question}
                            </h2>
                            <div className="mt-4 space-y-2">
                                {q.options.map((option, oi) => {
                                    const isChosen = chosen === oi;
                                    const isAnswer = q.answer === oi;
                                    const tone =
                                        chosen === undefined
                                            ? "bg-slate-50 ring-slate-200 hover:bg-emerald-50"
                                            : isAnswer
                                              ? "bg-emerald-100 ring-emerald-400"
                                              : isChosen
                                                ? "bg-rose-100 ring-rose-300"
                                                : "bg-slate-50 ring-slate-200 opacity-70";
                                    return (
                                        <button
                                            key={oi}
                                            type="button"
                                            disabled={chosen !== undefined}
                                            onClick={() =>
                                                setAnswers((prev) => ({
                                                    ...prev,
                                                    [qi]: oi,
                                                }))
                                            }
                                            className={`flex w-full items-start gap-2 rounded-2xl px-4 py-3 text-left font-medium text-slate-800 ring-1 ${tone}`}
                                        >
                                            {chosen !== undefined &&
                                                isAnswer && (
                                                    <CheckCircle2 className="mt-0.5 h-5 w-5 shrink-0 text-emerald-700" />
                                                )}
                                            {chosen !== undefined &&
                                                isChosen &&
                                                !isAnswer && (
                                                    <XCircle className="mt-0.5 h-5 w-5 shrink-0 text-rose-700" />
                                                )}
                                            {option}
                                        </button>
                                    );
                                })}
                            </div>
                            {chosen !== undefined && (
                                <p className="mt-3 rounded-2xl bg-amber-50 px-4 py-3 leading-6 text-amber-900 ring-1 ring-amber-200">
                                    {q.explanation}
                                </p>
                            )}
                        </section>
                    );
                })}

                {finished && (
                    <button
                        type="button"
                        onClick={() => setAnswers({})}
                        className="flex items-center gap-2 rounded-2xl bg-emerald-700 px-5 py-3 font-bold text-white hover:bg-emerald-800"
                    >
                        <RotateCcw className="h-5 w-5" />
                        Ulangi kuis
                    </button>
                )}
            </div>
        </RemajaLayout>
    );
}
