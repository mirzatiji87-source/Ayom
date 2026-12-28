import { Head, router, useForm, usePage } from "@inertiajs/react";
import { PiggyBank } from "lucide-react";

import RemajaLayout from "@/Layouts/RemajaLayout";
import { formatRupiah } from "@/lib/ayom-theme";

export default function TargetTabungan({
    goals = [],
    walletBalance = 0,
    availableBalance = 0,
}) {
    const { flash, errors } = usePage().props;
    const form = useForm({ title: "", target_amount: "", deadline: "" });
    const depositForms = {};

    const submit = (e) => {
        e.preventDefault();
        form.post(route("remaja.target-tabungan.store"), {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    };

    const deposit = (goalId) => {
        const amount = depositForms[goalId]?.value;
        if (!amount) return;
        router.post(
            route("remaja.target-tabungan.deposit", goalId),
            { amount },
            { preserveScroll: true },
        );
    };

    const inputCls =
        "w-full rounded-2xl border border-slate-300 px-4 py-3 focus:border-emerald-600 focus:outline-none";

    return (
        <RemajaLayout>
            <Head title="Target Tabungan" />
            <div className="mx-auto w-full max-w-3xl space-y-5">
                <section className="rounded-3xl bg-emerald-800 px-6 py-8 text-white sm:px-10">
                    <p className="flex items-center gap-2 text-sm font-semibold uppercase tracking-wide text-emerald-200">
                        <PiggyBank className="h-5 w-5" /> Target tabungan
                    </p>
                    <h1 className="mt-2 text-3xl font-extrabold">
                        Nabung buat yang kamu mau
                    </h1>
                    <p className="mt-2 text-emerald-100">
                        Setoran mengurangi saldo belanjamu dan tercatat
                        sebagai transaksi, jadi progresnya nyata. Saldo
                        dompetmu {formatRupiah(walletBalance)}, yang bebas
                        dipakai {formatRupiah(availableBalance)}.
                    </p>
                </section>

                {flash?.success && (
                    <p className="rounded-2xl bg-emerald-50 px-4 py-3 font-medium text-emerald-900 ring-1 ring-emerald-200">
                        {flash.success}
                    </p>
                )}
                {errors?.amount && (
                    <p className="rounded-2xl bg-rose-50 px-4 py-3 font-medium text-rose-800 ring-1 ring-rose-200">
                        {errors.amount}
                    </p>
                )}

                <form
                    onSubmit={submit}
                    className="space-y-4 rounded-3xl bg-white p-6 ring-1 ring-slate-200"
                >
                    <h2 className="text-lg font-bold">Target baru</h2>
                    <input
                        className={inputCls}
                        placeholder="Nama target, misalnya Sepatu futsal"
                        value={form.data.title}
                        onChange={(e) => form.setData("title", e.target.value)}
                        required
                    />
                    <div className="grid gap-4 sm:grid-cols-2">
                        <input
                            type="number"
                            min="1000"
                            className={inputCls}
                            placeholder="Nominal target (Rp)"
                            value={form.data.target_amount}
                            onChange={(e) =>
                                form.setData("target_amount", e.target.value)
                            }
                            required
                        />
                        <input
                            type="date"
                            className={inputCls}
                            value={form.data.deadline}
                            onChange={(e) =>
                                form.setData("deadline", e.target.value)
                            }
                        />
                    </div>
                    <button
                        type="submit"
                        disabled={form.processing}
                        className="rounded-2xl bg-emerald-700 px-5 py-3 font-bold text-white hover:bg-emerald-800 disabled:opacity-60"
                    >
                        Buat target
                    </button>
                </form>

                {goals.length === 0 ? (
                    <p className="rounded-3xl bg-white p-8 text-center text-slate-600 ring-1 ring-slate-200">
                        Belum ada target. Buat satu dan mulai dari setoran
                        kecil.
                    </p>
                ) : (
                    goals.map((goal) => (
                        <section
                            key={goal.id}
                            className="rounded-3xl bg-white p-6 ring-1 ring-slate-200"
                        >
                            <div className="flex flex-wrap justify-between gap-2">
                                <h2 className="text-lg font-bold">{goal.title}</h2>
                                <span className="font-semibold text-emerald-800">
                                    {goal.status === "completed"
                                        ? "Tercapai!"
                                        : `${goal.progress_percent}%`}
                                </span>
                            </div>
                            <p className="mt-1 text-slate-600">
                                {formatRupiah(goal.saved_amount)} dari{" "}
                                {formatRupiah(goal.target_amount)}
                                {goal.deadline
                                    ? ` • tenggat ${goal.deadline.slice(0, 10)}`
                                    : ""}
                            </p>
                            <div className="mt-3 h-3 rounded-full bg-slate-100">
                                <div
                                    className="h-3 rounded-full bg-emerald-600"
                                    style={{ width: `${goal.progress_percent}%` }}
                                />
                            </div>
                            {goal.status === "active" && (
                                <div className="mt-4 flex gap-2">
                                    <input
                                        type="number"
                                        min="1000"
                                        placeholder="Setor berapa? (Rp)"
                                        className={inputCls}
                                        ref={(el) => {
                                            depositForms[goal.id] = el;
                                        }}
                                    />
                                    <button
                                        type="button"
                                        onClick={() => deposit(goal.id)}
                                        className="shrink-0 rounded-2xl bg-emerald-700 px-5 py-3 font-bold text-white hover:bg-emerald-800"
                                    >
                                        Setor
                                    </button>
                                </div>
                            )}
                        </section>
                    ))
                )}
            </div>
        </RemajaLayout>
    );
}
