import { Head, useForm, usePage } from "@inertiajs/react";

import GuestLayout from "@/Layouts/GuestLayout";

export default function TerimaUndangan({ token, valid, name, email, role, familyName }) {
    const { errors } = usePage().props;
    const form = useForm({ password: "", password_confirmation: "" });

    const submit = (e) => {
        e.preventDefault();
        form.post(route("invitations.accept.store", token));
    };

    const inputCls =
        "w-full rounded-2xl border border-slate-300 px-4 py-3 focus:border-emerald-600 focus:outline-none";

    return (
        <GuestLayout>
            <Head title="Terima Undangan Ayom" />
            <div className="space-y-4">
                <h1 className="text-2xl font-extrabold text-slate-900">
                    Undangan bergabung ke Ayom
                </h1>
                {!valid ? (
                    <p className="rounded-2xl bg-rose-50 px-4 py-3 font-medium text-rose-800 ring-1 ring-rose-200">
                        Tautan undangan ini tidak berlaku atau sudah
                        kedaluwarsa. Minta tautan baru ke keluarga Anda.
                    </p>
                ) : (
                    <>
                        <p className="text-slate-600">
                            Halo {name}, Anda diundang ke {familyName} sebagai{" "}
                            {role} dengan email {email}. Atur kata sandi Anda
                            sendiri untuk mengaktifkan akun.
                        </p>
                        <form onSubmit={submit} className="space-y-4">
                            <div>
                                <label className="mb-1 block font-semibold">
                                    Kata sandi baru
                                </label>
                                <input
                                    type="password"
                                    className={inputCls}
                                    value={form.data.password}
                                    onChange={(e) =>
                                        form.setData("password", e.target.value)
                                    }
                                    required
                                />
                                {errors?.password && (
                                    <p className="mt-1 text-sm text-rose-700">
                                        {errors.password}
                                    </p>
                                )}
                            </div>
                            <div>
                                <label className="mb-1 block font-semibold">
                                    Ulangi kata sandi
                                </label>
                                <input
                                    type="password"
                                    className={inputCls}
                                    value={form.data.password_confirmation}
                                    onChange={(e) =>
                                        form.setData(
                                            "password_confirmation",
                                            e.target.value,
                                        )
                                    }
                                    required
                                />
                            </div>
                            <button
                                type="submit"
                                disabled={form.processing}
                                className="w-full rounded-2xl bg-emerald-700 px-5 py-3 font-bold text-white hover:bg-emerald-800 disabled:opacity-60"
                            >
                                Aktifkan akun saya
                            </button>
                        </form>
                    </>
                )}
            </div>
        </GuestLayout>
    );
}
