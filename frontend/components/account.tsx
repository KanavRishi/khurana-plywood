"use client";
import { useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { api } from "@/lib/api";
import { day, rupees } from "@/lib/format";
import type { Key } from "@/lib/i18n";
import type { Address, User } from "@/lib/types";
import { AddressForm, Alert, Empty, emptyAddress, Field } from "./bits";
import { Link, useShop } from "./ctx";
import { useSubmit } from "./form";
import { BusinessForm } from "./trade";

export function Login({ next }: { next?: string }) {
  const { t, href, reload } = useShop();
  const router = useRouter(), s = useSubmit();
  const [mode, setMode] = useState<"in" | "up" | "forgot" | "reset">("in");
  const [email, setEmail] = useState("");
  const [note, setNote] = useState("");
  const go = (m: typeof mode) => { setMode(m); s.setError(""); setNote(""); };
  const done = async () => { await reload(); router.push(next ?? href("/account")); router.refresh(); };
  const body = (e: React.FormEvent<HTMLFormElement>) => { e.preventDefault(); return Object.fromEntries(new FormData(e.currentTarget)) as Record<string, string>; };
  const title = { in: "signIn", up: "createAccount", forgot: "forgot", reset: "setPassword" }[mode] as Key;
  return (
    <div className="wrap max-w-md py-12"><h1 className="text-[2.2rem]">{t(title)}</h1><div className="mt-4 empty:hidden"><Alert tone="good">{note}</Alert></div>
      <form key={mode} className="mt-5 space-y-4" onSubmit={(e) => { const f = body(e); s.run(async () => {
        if (mode === "in") { await api("/auth/login", { body: { ...f, remember: f.remember === "on" } }); await done(); }
        if (mode === "up") { await api("/auth/register", { body: f }); await done(); }
        if (mode === "forgot") { await api("/auth/forgot", { body: f }); go("reset"); setNote(t("codeSent", { e: f.email })); }
        if (mode === "reset") { await api("/auth/reset", { body: { ...f, email } }); go("in"); setNote(t("passwordSet")); }
      }); }}>
        {mode === "up" && <Field label={t("name")} name="name" autoComplete="name" required error={s.fields.name} />}
        {mode !== "reset" && <Field label={t("email")} name="email" type="email" autoComplete="email" required value={email} onChange={(e) => setEmail(e.target.value)} error={s.fields.email} />}
        {mode === "up" && <Field label={t("phone")} name="phone" type="tel" autoComplete="tel" required error={s.fields.phone} />}
        {mode === "reset" && <Field label={t("code")} name="code" inputMode="numeric" autoComplete="one-time-code" pattern="\d{6}" maxLength={6} required error={s.fields.code} />}
        {mode !== "forgot" && <Field label={t(mode === "reset" ? "newPassword" : "password")} name="password" type="password" autoComplete={mode === "in" ? "current-password" : "new-password"} required hint={mode === "in" ? undefined : t("passHint")} error={s.fields.password} />}
        {mode === "in" && <label className="flex min-h-11 items-center gap-2.5"><input type="checkbox" name="remember" className="h-[18px] w-[18px] accent-forest" />{t("remember")}</label>}
        <Alert>{s.error}</Alert><button className="btn btn-main w-full" disabled={s.busy}>{t(mode === "forgot" ? "sendCode" : title)}</button></form>
      <div className="mt-6 space-y-2">{mode === "in" ? <><p><button className="link" onClick={() => go("forgot")}>{t("forgot")}</button></p><p>{t("newHere")} <button className="link" onClick={() => go("up")}>{t("createAccount")}</button></p></> : <p>{t("already")} <button className="link" onClick={() => go("in")}>{t("signIn")}</button></p>}</div></div>
  );
}

export function VerifyEmail() {
  const { t, user, setUser, toast } = useShop();
  const s = useSubmit();
  if (!user || user.verified) return null;
  return <form className="border-l-4 border-gold bg-white p-5" onSubmit={(e) => { e.preventDefault(); const f = Object.fromEntries(new FormData(e.currentTarget)); s.run(async () => setUser((await api<{ user: User }>("/auth/verify", { body: f })).user)); }}><h2 className="text-xl">{t("verifyEmail")}</h2><p className="mt-1">{t("verifyBody", { e: user.email })}</p><div className="mt-3 flex flex-wrap items-end gap-3"><Field label={t("code")} name="code" inputMode="numeric" autoComplete="one-time-code" pattern="\d{6}" maxLength={6} required className="w-36" /><button className="btn btn-main" disabled={s.busy}>{t("verify")}</button><button type="button" className="link min-h-11" onClick={() => s.run(async () => { await api("/auth/resend", { method: "POST" }); toast({ text: t("codeSent", { e: user.email }) }); })}>{t("resend")}</button></div><Alert>{s.error}</Alert></form>;
}

const TABS: [string, Key][] = [["orders", "orders"], ["quotes", "quotes"], ["payments", "payments"], ["addresses", "addresses"], ["business", "business"], ["support", "support"], ["profile", "profile"]];
export function Account({ tab }: { tab: string }) {
  const { t, user, ready, href, reload } = useShop();
  const router = useRouter();
  if (!ready) return <div className="wrap py-12"><div className="skeleton h-72" /></div>;
  if (!user) return <div className="wrap"><Empty title={t("pleaseSignIn")}><Link className="btn btn-main" href={`/login?next=${encodeURIComponent(href("/account"))}`}>{t("signIn")}</Link></Empty></div>;
  const Body = { orders: Orders, quotes: Quotes, payments: Payments, addresses: Addresses, business: BusinessForm, support: Support, profile: Profile }[tab] ?? Orders;
  return <div className="wrap grid gap-8 py-8 lg:grid-cols-[210px_1fr]"><aside><p className="text-xl font-semibold">{user.name}</p><nav className="mt-3 flex gap-1 overflow-auto border-b lg:flex-col lg:border-0" aria-label={t("account")}>{TABS.map(([k, l]) => <Link key={k} href={`/account/${k}`} aria-current={tab === k ? "page" : undefined} className={`whitespace-nowrap px-3 py-2.5 lg:border-l-2 lg:border-b-0 border-b-2 ${tab === k ? "border-forest font-semibold" : "border-transparent hover:border-gold"}`}>{t(l)}</Link>)}{user.is_staff && <a href="/admin" className="whitespace-nowrap px-3 py-2.5 text-walnut">{t("admin")}</a>}<button className="whitespace-nowrap px-3 py-2.5 text-left text-soft" onClick={async () => { await api("/auth/logout", { method: "POST" }); await reload(); router.push(href("/")); router.refresh(); }}>{t("signOut")}</button></nav></aside><div className="min-w-0 space-y-6"><VerifyEmail /><h1 className="text-[2rem]">{t(TABS.find((x) => x[0] === tab)?.[1] ?? "orders")}</h1><Body /></div></div>;
}

function useList<T>(path: string) { const [d, setD] = useState<T[] | null>(null); const [err, setErr] = useState(""); useEffect(() => { api<{ data: T[] }>(path).then((r) => setD(r.data)).catch((e) => setErr(e.message)); }, [path]); return { d, err, setD }; }
const Wait = ({ err }: { err: string }) => err ? <Alert>{err}</Alert> : <div className="skeleton h-40" />;

function Orders() {
  const { t, locale } = useShop();
  const [page, setPage] = useState(1);
  const [r, setR] = useState<any>(null), [err, setErr] = useState("");
  useEffect(() => { api(`/account/orders?page=${page}`).then(setR).catch((e) => setErr(e.message)); }, [page]);
  if (!r) return <Wait err={err} />;
  if (!r.data.length) return <Empty title={t("noOrders")}><Link className="btn btn-main" href="/shop">{t("shopAll")}</Link></Empty>;
  return <><ul className="divide-y border-y bg-white">{r.data.map((o: any) => <li key={o.number} className="relative grid gap-1 p-4 sm:grid-cols-[1fr_auto] hover:bg-sand"><div><Link href={`/order/${o.token}`} className="font-semibold after:absolute after:inset-0">{o.number}</Link><p className="text-soft">{day(o.placed_at, locale)}. {o.first_item}{o.items_count > 1 && ` +${o.items_count - 1}`}</p></div><div className="sm:text-right"><p className="font-semibold">{rupees(o.grand_total)}</p><p>{t(`st_${o.status}` as Key)}</p></div></li>)}</ul>{r.meta.pages > 1 && <div className="flex justify-between"><button className="btn btn-line" disabled={page <= 1} onClick={() => setPage(page - 1)}>{t("prev")}</button><button className="btn btn-line" disabled={page >= r.meta.pages} onClick={() => setPage(page + 1)}>{t("next")}</button></div>}</>;
}
function Quotes() {
  const { t, locale } = useShop(); const { d, err } = useList<any>("/account/quotes");
  if (!d) return <Wait err={err} />;
  return <>{d.length ? <ul className="divide-y border-y bg-white">{d.map((q) => <li key={q.number} className="relative flex justify-between gap-4 p-4 hover:bg-sand"><div><Link href={`/quote/${q.token}`} className="font-semibold after:absolute after:inset-0">{q.number}</Link><p className="text-soft">{day(q.at, locale)}</p></div><div className="text-right"><p>{t(`q_${q.status}` as Key)}</p>{q.status !== "requested" && <p className="font-semibold">{rupees(q.grand_total)}</p>}</div></li>)}</ul> : <p className="text-soft">{t("nothingYet")}</p>}<Link className="btn btn-main" href="/quote">{t("getQuote")}</Link></>;
}
function Payments() {
  const { t, locale } = useShop(); const { d, err } = useList<any>("/account/payments");
  if (!d) return <Wait err={err} />;
  return d.length ? <div className="panel overflow-auto"><table className="table"><tbody>{d.map((p, i) => <tr key={i}><td>{day(p.at, locale)}</td><td><Link className="link" href={`/order/${p.token}`}>{p.order}</Link></td><td className="num font-semibold">{rupees(p.amount)}</td></tr>)}</tbody></table></div> : <p className="text-soft">{t("nothingYet")}</p>;
}
function Addresses() {
  const { t } = useShop(); const { d, err, setD } = useList<Address>("/account/addresses"); const s = useSubmit();
  const [ed, setEd] = useState<Address | null>(null), [main, setMain] = useState(false);
  if (!d) return <Wait err={err} />;
  if (ed) return <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); const { id, name, phone, line1, line2, city, state, pincode } = ed; s.run(async () => { setD((await api(`/account/addresses${id ? `/${id}` : ""}`, { method: id ? "PUT" : "POST", body: { address: { name, phone, line1, line2: line2 || null, city, state, pincode }, is_default: main } })).data); setEd(null); }); }}><AddressForm prefix="address" value={ed} onChange={setEd} errors={s.fields} /><label className="flex min-h-11 items-center gap-2.5"><input type="checkbox" className="accent-forest" checked={main} onChange={(e) => setMain(e.target.checked)} />{t("makeDefault")}</label><Alert>{s.error}</Alert><div className="flex gap-3"><button className="btn btn-main" disabled={s.busy}>{t("save")}</button><button type="button" className="btn btn-line" onClick={() => setEd(null)}>{t("cancel")}</button></div></form>;
  return <><ul className="grid gap-4 sm:grid-cols-2">{d.map((a) => <li key={a.id} className="panel p-4">{a.is_default && <p className="text-sm text-good">{t("mainAddress")}</p>}<p className="font-semibold">{a.name}</p><p>{a.line1}{a.line2 && `, ${a.line2}`}<br />{a.city}, {a.state} {a.pincode}<br />{a.phone}</p><div className="mt-2 flex gap-4"><button className="link" onClick={() => { setEd(a); setMain(!!a.is_default); }}>{t("edit")}</button><button className="link" onClick={() => s.run(async () => setD((await api(`/account/addresses/${a.id}`, { method: "DELETE" })).data))}>{t("remove")}</button></div></li>)}</ul><button className="btn btn-main" onClick={() => { setEd(emptyAddress); setMain(!d.length); }}>{t("addAddress")}</button></>;
}
function Support() {
  const { t, locale } = useShop(); const { d, err } = useList<any>("/account/support");
  if (!d) return <Wait err={err} />;
  return <>{d.length ? <ul className="divide-y border-y">{d.map((x) => <li key={x.id} className="py-4"><p className="font-semibold">{x.subject}</p><p className="text-sm text-soft">{day(x.created_at, locale)}</p><p>{x.message}</p>{x.reply && <p className="mt-2 border-l-4 border-gold bg-white px-4 py-2">{x.reply}</p>}</li>)}</ul> : <p className="text-soft">{t("nothingYet")}</p>}<Link href="/contact" className="btn btn-main">{t("writeUs")}</Link></>;
}
function Profile() {
  const { t, user, setUser, toast } = useShop(); const s = useSubmit();
  return <form className="max-w-md space-y-4" onSubmit={(e) => { e.preventDefault(); const el = e.currentTarget; const f = Object.fromEntries(new FormData(el)) as Record<string, any>; f.marketing_consent = f.marketing_consent === "on"; if (!f.password) { delete f.password; delete f.current_password; } s.run(async () => { setUser((await api("/account", { method: "PATCH", body: f })).user); toast({ text: t("saved") }); (el.elements.namedItem("password") as HTMLInputElement).value = ""; }); }}><Field label={t("name")} name="name" required defaultValue={user!.name} error={s.fields.name} /><Field label={t("email")} value={user!.email} readOnly disabled /><Field label={t("phone")} name="phone" type="tel" required defaultValue={user!.phone ?? ""} error={s.fields.phone} /><label className="flex min-h-11 items-center gap-2.5"><input type="checkbox" name="marketing_consent" className="accent-forest" defaultChecked={user!.marketing_consent} />{t("consent")}</label><h2 className="pt-3 text-xl">{t("changePassword")}</h2><Field label={t("currentPassword")} name="current_password" type="password" autoComplete="current-password" /><Field label={t("newPassword")} name="password" type="password" autoComplete="new-password" hint={t("passHint")} error={s.fields.password} /><Alert>{s.error}</Alert><button className="btn btn-main" disabled={s.busy}>{t("save")}</button></form>;
}
