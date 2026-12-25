"use client";
import { useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { api } from "@/lib/api";
import type { Card } from "@/lib/types";
import { Alert, Area, Empty, Field, Grid } from "./bits";
import { Link, useShop } from "./ctx";
import { useSubmit } from "./form";
import { StoreCard } from "./store";

export function Track() {
  const { t, href } = useShop();
  const router = useRouter(), s = useSubmit();
  return <div className="wrap max-w-xl py-10"><h1 className="text-[2.2rem]">{t("trackOrder")}</h1><p className="mt-2 text-soft">{t("trackBody")}</p>
    <form className="mt-6 space-y-4" onSubmit={(e) => { e.preventDefault(); const f = Object.fromEntries(new FormData(e.currentTarget)); s.run(async () => router.push(href(`/order/${(await api("/orders/track", { body: f })).token}`))); }}><Field label={t("orderNumber")} name="number" required placeholder="KP-2612-0001" /><Field label={t("phone")} name="phone" type="tel" required /><Alert>{s.error}</Alert><button className="btn btn-main" disabled={s.busy}>{t("findOrder")}</button></form></div>;
}

export function Wishlist() {
  const { t, user, ready, wish } = useShop();
  const [items, setItems] = useState<Card[] | null>(null);
  useEffect(() => { if (user) api<{ data: Card[] }>("/wishlist").then((r) => setItems(r.data)).catch(() => setItems([])); }, [user, wish.length]);
  if (ready && !user) return <div className="wrap"><Empty title={t("pleaseSignIn")}><Link className="btn btn-main" href="/login?next=/wishlist">{t("signIn")}</Link></Empty></div>;
  return <div className="wrap py-8"><h1 className="mb-6 text-[2.2rem]">{t("wishlist")}</h1>{!items ? <div className="skeleton h-64" /> : items.length ? <Grid items={items} /> : <Empty title={t("wishEmpty")} body={t("wishEmptyBody")}><Link className="btn btn-main" href="/shop">{t("shopAll")}</Link></Empty>}</div>;
}

export function Bulk() {
  const { t, setCart, locale } = useShop();
  const s = useSubmit();
  const [text, setText] = useState("");
  const [file, setFile] = useState<File | null>(null);
  const [r, setR] = useState<{ added: number; errors: { row: number; sku: string; message: string }[] } | null>(null);
  return <div className="wrap max-w-3xl py-10"><h1 className="text-[2.2rem]">{t("bulkOrder")}</h1><p className="mt-2 text-soft">{t("bulkBody")}</p>
    <form className="mt-6 space-y-5" onSubmit={(e) => { e.preventDefault(); s.run(async () => { const f = new FormData(); if (file) f.set("file", file); else f.set("text", text); const x = await api("/cart/bulk", { form: f }); setCart(x.cart); setR(x); setText(""); setFile(null); }); }}>
      <label className="btn btn-line">{file ? file.name : t("chooseFile")}<input type="file" accept=".csv,.xlsx" className="sr-only" onChange={(e) => setFile(e.target.files?.[0] ?? null)} /></label>
      {!file && <Area label={t("pasteList")} rows={8} value={text} onChange={(e) => setText(e.target.value)} placeholder={"APC-18-84, 25\nJWA-2, 4"} />}
      <Alert>{s.error}</Alert><button className="btn btn-main" disabled={s.busy || (!file && !text.trim())}>{t("addAll")}</button></form>
    {r && <div className="mt-6 space-y-4"><Alert tone="good">{t("bulkDone", { n: r.added })} <Link href="/cart" className="link ml-2">{t("viewCart")}</Link></Alert>{r.errors.length > 0 && <div><h2 className="text-lg">{t("bulkProblems")}</h2><table className="table"><tbody>{r.errors.map((e) => <tr key={e.row}><td>{t("row")} {e.row}</td><td>{e.sku}</td><td>{locale === "en" ? e.message : t("checkThis")}</td></tr>)}</tbody></table></div>}</div>}</div>;
}

export function Contact() {
  const { t, user } = useShop();
  const s = useSubmit();
  const [done, setDone] = useState(false);
  return <div className="wrap py-10"><h1 className="text-[2.2rem]">{t("contact")}</h1><div className="mt-6 grid gap-10 lg:grid-cols-2"><StoreCard />
    {done ? <Alert tone="good">{t("messageSent")}</Alert> : <form key={user?.id} className="space-y-4" onSubmit={(e) => { e.preventDefault(); const f = Object.fromEntries([...new FormData(e.currentTarget)].filter(([, v]) => v)); s.run(async () => { await api("/support", { body: f }); setDone(true); }); }}><h2 className="text-2xl">{t("writeUs")}</h2><div className="grid gap-4 sm:grid-cols-2"><Field label={t("name")} name="name" required defaultValue={user?.name} error={s.fields.name} /><Field label={t("phone")} name="phone" type="tel" required defaultValue={user?.phone ?? ""} error={s.fields.phone} /></div><Field label={t("email")} name="email" type="email" defaultValue={user?.email} error={s.fields.email} /><Field label={t("subject")} name="subject" required maxLength={160} /><Area label={t("message")} name="message" required rows={5} maxLength={3000} /><Alert>{s.error}</Alert><button className="btn btn-main" disabled={s.busy}>{t("sendMessage")}</button></form>}</div></div>;
}
