"use client";
import { X } from "lucide-react";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { api } from "@/lib/api";
import { day, rupees } from "@/lib/format";
import type { Key } from "@/lib/i18n";
import { Alert, Area, Field, Select, useUnit } from "./bits";
import { Checkout } from "./checkout";
import { Link, useShop } from "./ctx";
import { useSubmit } from "./form";
import { VerifyEmail } from "./account";

export function BusinessForm() {
  const { t, user, setUser } = useShop();
  const s = useSubmit();
  const b = user?.business;
  if (!user) return <div><p className="text-lg">{t("signInApply")}</p><Link className="btn btn-main mt-4" href="/login?next=/wholesale">{t("signIn")}</Link></div>;
  if (!user.verified) return <VerifyEmail />;
  if (b && b.status !== "rejected") return <div className="space-y-5"><Alert tone={b.status === "approved" ? "good" : "note"}>{t(b.status === "approved" ? "bizApproved" : b.status === "pending" ? "bizPending" : "bizSuspended")}</Alert><p><strong className="font-semibold">{b.legal_name}</strong><br />GSTIN {b.gstin}</p>
    {b.status === "approved" && Number(b.credit_limit) > 0 && <dl className="grid grid-cols-3 gap-px border bg-line">{[[t("creditLimit"), rupees(b.credit_limit)], [t("creditUsed"), rupees(b.credit_used)], [t("creditDays"), b.credit_days]].map(([a, x]) => <div key={a} className="bg-white p-4"><dt className="text-soft">{a}</dt><dd className="text-xl font-semibold">{x}</dd></div>)}</dl>}
    {b.status === "approved" && <div className="flex flex-wrap gap-3"><Link className="btn btn-main" href="/shop">{t("shopAll")}</Link><Link className="btn btn-line" href="/bulk-order">{t("bulkOrder")}</Link></div>}</div>;
  return <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); const f = Object.fromEntries([...new FormData(e.currentTarget)].filter(([, v]) => v)); s.run(async () => setUser((await api("/business", { body: f })).user)); }}>
    {b?.status === "rejected" && <Alert>{t("bizRejected")} {b.status_note}</Alert>}
    <Field label={t("legalName")} name="legal_name" required maxLength={160} defaultValue={b?.legal_name} error={s.fields.legal_name} /><Field label={t("tradeName")} name="trade_name" maxLength={160} /><Field label="GSTIN" name="gstin" required maxLength={15} className="[&_input]:uppercase" error={s.fields.gstin} />
    <Select label={t("bizType")} name="business_type" required>{["retailer", "contractor", "furniture_maker", "interior_designer", "builder", "other"].map((x) => <option key={x} value={x}>{t(`b_${x}` as Key)}</option>)}</Select>{s.error && !s.fields.gstin && <Alert>{s.error}</Alert>}<button className="btn btn-main" disabled={s.busy}>{t("applyNow")}</button></form>;
}

export function Wholesale() {
  const { t, ready } = useShop();
  return <div className="wrap grid gap-12 py-10 lg:grid-cols-2"><div><h1 className="text-[2.6rem]">{t("tradePageTitle")}</h1><p className="mt-4 text-lg">{t("tradePageBody")}</p><ul className="mt-6 divide-y border-y">{(["t1", "t2", "t3", "t4"] as const).map((k) => <li key={k} className="py-3">{t(k)}</li>)}</ul></div><div className="panel h-fit p-6 md:p-8"><h2 className="mb-5 text-2xl">{t("business")}</h2>{ready ? <BusinessForm /> : <div className="skeleton h-48" />}</div></div>;
}

type Item = { key: number; description: string; dimensions: string; quantity: string; unit: string };
export function QuoteForm({ item }: { item?: string }) {
  const { t, user, href } = useShop();
  const unit = useUnit(), router = useRouter(), s = useSubmit();
  const blank = (d = ""): Item => ({ key: Math.random(), description: d, dimensions: "", quantity: "1", unit: "piece" });
  const [items, setItems] = useState<Item[]>(() => [{ ...blank(item), key: 0 }]);
  const [file, setFile] = useState<File | null>(null);
  const put = (n: number, x: Partial<Item>) => setItems(items.map((i, k) => (k === n ? { ...i, ...x } : i)));
  return <div className="wrap max-w-4xl py-10"><h1 className="text-[2.2rem]">{t("getQuote")}</h1><p className="mt-2 max-w-2xl text-soft">{t("quoteBody")}</p>
    <form key={user?.id} className="mt-7 space-y-8" onSubmit={(e) => { e.preventDefault(); const f = new FormData(e.currentTarget); items.filter((i) => i.description.trim()).forEach((i, n) => (["description", "dimensions", "quantity", "unit"] as const).forEach((k) => i[k] && f.set(`items[${n}][${k}]`, i[k]))); if (file) f.set("attachment", file); for (const [k, v] of [...f]) if (v === "") f.delete(k); s.run(async () => router.push(href(`/quote/${(await api("/quotes", { form: f })).token}`))); }}>
      <fieldset><legend className="mb-3 text-xl font-semibold">{t("whatNeed")}</legend><div className="space-y-4">{items.map((i, n) => <div key={i.key} className="grid gap-3 border-b pb-4 sm:grid-cols-[2fr_1.3fr_5.5rem_7rem_2.75rem]"><Field label={t("item")} value={i.description} onChange={(e) => put(n, { description: e.target.value })} placeholder={t("itemHint")} maxLength={300} /><Field label={t("dims")} value={i.dimensions} onChange={(e) => put(n, { dimensions: e.target.value })} placeholder={t("dimsHint")} maxLength={120} /><Field label={t("quantity")} inputMode="decimal" value={i.quantity} onChange={(e) => put(n, { quantity: e.target.value })} error={s.fields[`items.${n}.quantity`]} /><Select label={t("unit")} value={i.unit} onChange={(e) => put(n, { unit: e.target.value })}>{["piece", "sheet", "bundle", "box", "packet", "kg", "sqft", "sqm"].map((u) => <option key={u} value={u}>{unit(u)}</option>)}</Select>{items.length > 1 && <button type="button" className="flex h-11 items-center justify-center self-end border" aria-label={t("remove")} onClick={() => setItems(items.filter((_, k) => k !== n))}><X size={18} /></button>}</div>)}</div><button type="button" className="link mt-3" onClick={() => setItems([...items, blank()])}>{t("addItem")}</button></fieldset>
      <div className="space-y-4"><Area label={t("message")} name="message" maxLength={3000} rows={4} /><div><span className="label">{t("attach")}</span><label className="btn btn-line">{file ? file.name : t("chooseFile")}<input type="file" className="sr-only" accept=".pdf,.jpg,.jpeg,.png,.webp,.xlsx,.csv" onChange={(e) => setFile(e.target.files?.[0] ?? null)} /></label>{s.fields.attachment && <p className="text-bad">{s.fields.attachment}</p>}</div></div>
      <fieldset className="grid gap-4 sm:grid-cols-2"><legend className="mb-3 text-xl font-semibold">{t("yourDetails")}</legend><Field label={t("name")} name="customer_name" required defaultValue={user?.name} error={s.fields.customer_name} /><Field label={t("phone")} name="phone" type="tel" required defaultValue={user?.phone ?? ""} error={s.fields.phone} /><Field label={t("email")} name="email" type="email" required defaultValue={user?.email} error={s.fields.email} /><Field label={t("pincode")} name="pincode" inputMode="numeric" maxLength={6} error={s.fields.pincode} /><Field className="sm:col-span-2" label={t("businessName")} name="business_name" defaultValue={user?.business?.legal_name} /></fieldset>
      <Alert>{s.error}</Alert><button className="btn btn-main" disabled={s.busy}>{t("sendRequest")}</button></form></div>;
}

export function QuoteView({ token, initial }: { token: string; initial: any }) {
  const { t, locale } = useShop();
  const unit = useUnit(), s = useSubmit();
  const [q, setQ] = useState(initial);
  const [accept, setAccept] = useState(false);
  const open = q.status === "quoted" && !q.expired;
  if (accept) return <Checkout quote={{ token, total: Number(q.grand_total), delivery: Number(q.delivery_charge), customer: { name: q.customer_name, email: q.email, phone: q.phone } }} />;
  return <div className="wrap max-w-4xl py-10"><h1 className="text-[2.2rem]">{t("quotation")} {q.number}</h1><p className="mt-1 text-lg">{t(`q_${q.expired && q.status === "quoted" ? "expired" : q.status}` as Key)}{q.valid_until && open && `. ${t("validUntil", { d: day(q.valid_until, locale) })}`}</p>
    {q.status === "requested" && <div className="mt-4"><Alert tone="good">{t("quoteWaiting")}</Alert></div>}{q.reply && <p className="mt-4 whitespace-pre-line border-l-4 border-gold bg-white px-4 py-3">{q.reply}</p>}{q.message && <p className="mt-4 whitespace-pre-line text-soft">{q.message}</p>}{q.attachment_name && <p className="mt-1 text-soft">{q.attachment_name}</p>}
    {q.items.length > 0 && <div className="panel mt-6 overflow-auto"><table className="table"><thead><tr><th>{t("item")}</th><th className="num">{t("quantity")}</th>{q.grand_total && <><th className="num">{t("price")}</th><th className="num">{t("total")}</th></>}</tr></thead><tbody>{q.items.map((i: any, n: number) => <tr key={n}><td>{i.description}{i.dimensions && <><br /><span className="text-soft">{i.dimensions}</span></>}</td><td className="num">{i.quantity} {unit(i.unit)}</td>{q.grand_total && <><td className="num">{i.unit_price && rupees(i.unit_price)}</td><td className="num">{i.total && rupees(i.total)}</td></>}</tr>)}{q.grand_total && <><tr><td colSpan={3} className="num">{t("delivery")}</td><td className="num">{Number(q.delivery_charge) ? rupees(q.delivery_charge) : t("free")}</td></tr><tr><td colSpan={3} className="num font-semibold">{t("total")}</td><td className="num text-xl font-semibold">{rupees(q.grand_total)}</td></tr></>}</tbody></table></div>}
    {q.grand_total && <p className="mt-2 text-right text-sm text-soft">{t("inclGst")}</p>}
    <Alert>{s.error}</Alert><div className="mt-6 flex flex-wrap gap-3">{open && <><button className="btn btn-main" onClick={() => { setAccept(true); scrollTo(0, 0); }}>{t("acceptQuote")}</button><button className="btn btn-line" onClick={() => s.run(async () => setQ((await api(`/quotes/${token}/decline`, { method: "POST" })).quote))}>{t("decline")}</button></>}{q.order_token && <Link className="btn btn-main" href={`/order/${q.order_token}`}>{t("viewOrder")}</Link>}</div></div>;
}
