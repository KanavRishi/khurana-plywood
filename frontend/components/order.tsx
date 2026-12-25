"use client";
import { useState } from "react";
import { api } from "@/lib/api";
import { day, dayTime, rupees } from "@/lib/format";
import type { Key } from "@/lib/i18n";
import { MaterialArt } from "./art";
import { Alert, Area, Field, Select, useUnit } from "./bits";
import { Link, useShop } from "./ctx";
import { useSubmit } from "./form";
import { payOnline } from "./pay";

const STEPS = ["pending", "confirmed", "packed", "shipped", "delivered"];
const RANK: Record<string, number> = { payment_processing: 0, pending: 0, confirmed: 1, processing: 1, packed: 2, ready_for_dispatch: 2, shipped: 3, out_for_delivery: 3, delivered: 4 };

export function OrderView({ initial, fresh }: { initial: any; fresh: boolean }) {
  const { t, locale } = useShop();
  const unit = useUnit();
  const [o, setO] = useState(initial);
  const s = useSubmit();
  const [ask, setAsk] = useState(false);
  const [ret, setRet] = useState<{ id: number; q: string; reason: string; details: string } | null>(null);
  const st = (x: string) => t(`st_${x}` as Key);
  const url = `/orders/${o.token}`;
  const ended = ["cancelled", "returned", "refunded"].includes(o.status);
  const refresh = async () => setO((await api(url)).order);
  return (
    <div className="wrap py-8">
      {fresh && !ended && <div className="mb-6"><Alert tone="good"><strong className="font-semibold">{t("thanks", { n: o.customer_name })}</strong><br />{t("keepLink", { e: o.email })}</Alert></div>}
      <div className="flex flex-wrap items-end justify-between gap-3"><div><h1 className="text-[2.2rem]">{t("order")} {o.number}</h1><p className="text-soft">{t("placedOn", { d: day(o.placed_at, locale) })}</p></div><div className="flex flex-wrap gap-3">{o.invoice_ready && <a className="btn btn-line" href={`/api/v1${url}/invoice`} target="_blank" rel="noreferrer">{t("invoice")}</a>}{o.can_cancel && !ask && <button className="btn btn-line" onClick={() => setAsk(true)}>{t("cancelOrder")}</button>}</div></div>
      {ask && <div className="mt-4 flex flex-wrap items-center gap-3 border bg-white p-4"><p className="mr-auto font-semibold">{t("cancelSure")}</p><button className="btn btn-line" onClick={() => setAsk(false)}>{t("keepOrder")}</button><button className="btn btn-bad" disabled={s.busy} onClick={() => s.run(async () => { setO((await api(`${url}/cancel`, { method: "POST" })).order); setAsk(false); })}>{t("cancelOrder")}</button></div>}
      {s.error && <div className="mt-4"><Alert>{s.error}</Alert></div>}
      {o.status === "payment_processing" && <div className="mt-5 flex flex-wrap items-center justify-between gap-4 bg-sand p-5"><p>{o.pay_before && t("payBefore", { t: dayTime(o.pay_before, locale) })}</p><button className="btn btn-main" disabled={s.busy} onClick={() => s.run(async () => { const r = await payOnline(o.token); await refresh(); if (r === "closed") throw new Error(t("payFailed")); })}>{t("payNow", { x: rupees(o.grand_total) })}</button></div>}
      {o.payment_method === "bank_transfer" && o.payment_status === "unpaid" && !ended && <div className="mt-5 bg-sand p-5"><p className="font-semibold">{t("bankDetails")}</p><p className="whitespace-pre-line">{o.bank_details ?? t("bankSoon")}</p></div>}

      {ended ? <p className="mt-6 text-2xl font-semibold text-bad">{st(o.status)}</p> : <ol className="mt-8 grid grid-cols-5" aria-label={t("progress")}>{STEPS.map((x, i) => { const done = i <= RANK[o.status]; const now = i === RANK[o.status]; return <li key={x} aria-current={now ? "step" : undefined} className="text-center"><span className={`block h-2.5 border-r-2 border-paper ${done ? "bg-forest" : "bg-line"}`} /><span className={`mt-2 block px-1 text-sm leading-tight sm:text-base ${now ? "font-semibold" : done ? "" : "text-soft"}`}>{now ? st(o.status) : st(x)}</span></li>; })}</ol>}

      <div className="mt-10 grid gap-10 lg:grid-cols-[1fr_360px]">
        <div>
          <ul className="divide-y border-y">{o.items.map((i: any) => <li key={i.id} className="py-4"><div className="grid grid-cols-[72px_1fr_auto] gap-4">{i.image ? <img src={i.image} alt="" className="aspect-[5/4] object-cover" /> : <MaterialArt art={i.art} mm={parseFloat(i.label) || 18} className="aspect-[5/4] w-full" />}<div>{i.slug ? <Link href={`/p/${i.slug}`} className="font-semibold hover:underline">{i.name}</Link> : <span className="font-semibold">{i.name}</span>}<p className="text-soft">{i.label}</p><p>{i.quantity} {unit(i.unit)} × {rupees(i.price)}</p>{o.can_return && Number(i.returnable) > 0 && ret?.id !== i.id && <button className="link mt-1" onClick={() => setRet({ id: i.id, q: i.returnable, reason: "damaged", details: "" })}>{t("returnItem")}</button>}</div><p className="font-semibold">{rupees(i.total)}</p></div>
            {ret?.id === i.id && <form className="mt-4 grid gap-4 bg-sand p-4 sm:grid-cols-2" onSubmit={(e) => { e.preventDefault(); s.run(async () => { setO((await api(`${url}/returns`, { body: { item_id: ret!.id, quantity: ret!.q, reason: ret!.reason, details: ret!.details || null } })).order); setRet(null); }); }}><Field label={t("quantity")} value={ret!.q} onChange={(e) => setRet({ ...ret!, q: e.target.value })} inputMode="decimal" required /><Select label={t("returnReason")} value={ret!.reason} onChange={(e) => setRet({ ...ret!, reason: e.target.value })}>{["damaged", "wrong_item", "quality", "not_needed", "other"].map((r) => <option key={r} value={r}>{t(`r_${r}` as Key)}</option>)}</Select><Area className="sm:col-span-2" label={t("details")} value={ret!.details} onChange={(e) => setRet({ ...ret!, details: e.target.value })} maxLength={1000} /><div className="flex gap-3 sm:col-span-2"><button className="btn btn-main" disabled={s.busy}>{t("sendReturn")}</button><button type="button" className="btn btn-line" onClick={() => setRet(null)}>{t("cancel")}</button></div></form>}</li>)}</ul>
          {o.shipments.length > 0 && <section className="mt-8 space-y-3">{o.shipments.map((x: any) => <div key={x.number} className="border-l-4 border-forest bg-white px-4 py-3"><p className="font-semibold">{t("shipment", { n: x.number })}, {dayTime(x.dispatched_at, locale)}</p><p>{[x.carrier, x.tracking_number && `${t("tracking")}: ${x.tracking_number}`, x.vehicle_number && `${t("vehicle")}: ${x.vehicle_number}`, x.driver_phone && `${t("driver")}: ${x.driver_phone}`].filter(Boolean).join(", ")}</p></div>)}</section>}
          {o.returns.length > 0 && <section className="mt-8"><h2 className="text-xl">{t("returnsLabel")}</h2><ul>{o.returns.map((r: any) => <li key={r.number} className="border-b py-2">{r.number}: {r.quantity}, {t(`s_${r.status}` as Key)}{r.note && `. ${r.note}`}</li>)}</ul></section>}
          <section className="mt-8"><h2 className="text-xl">{t("progress")}</h2><ol className="mt-2">{o.history.map((h: any, n: number) => <li key={n} className="flex gap-4 py-1.5"><time className="w-36 shrink-0 text-soft" dateTime={h.at}>{dayTime(h.at, locale)}</time><span>{st(h.status)}</span></li>)}</ol></section>
        </div>
        <aside className="space-y-6"><div className="panel p-5"><dl>{([[t("subtotal"), rupees(o.subtotal)], ...(Number(o.coupon_discount) ? [[t("couponOff", { c: o.coupon_code }), `−${rupees(o.coupon_discount)}`]] : []), [t("delivery"), Number(o.delivery_charge) ? rupees(o.delivery_charge) : t("free")]] as string[][]).map(([a, b]) => <div key={a} className="flex justify-between py-1"><dt>{a}</dt><dd>{b}</dd></div>)}<div className="mt-2 flex items-baseline justify-between border-t pt-3"><dt className="text-lg font-semibold">{t("total")}</dt><dd className="text-2xl font-semibold">{rupees(o.grand_total)}</dd></div><p className="text-right text-sm text-soft">{t("gstIn", { x: rupees(o.tax_total, true) })}</p>{Number(o.paid_total) > 0 && <div className="flex justify-between py-1 text-good"><dt>{t("paidSoFar")}</dt><dd>{rupees(o.paid_total)}</dd></div>}{Number(o.refunded_total) > 0 && <div className="flex justify-between py-1"><dt>{t("refunded")}</dt><dd>{rupees(o.refunded_total)}</dd></div>}</dl></div>
          <div><h2 className="text-lg">{o.fulfilment === "pickup" ? t("pickup") : t("address")}</h2>{o.shipping_address && <address className="not-italic">{o.shipping_address.name}<br />{o.shipping_address.line1}{o.shipping_address.line2 && <>, {o.shipping_address.line2}</>}<br />{o.shipping_address.city}, {o.shipping_address.state} {o.shipping_address.pincode}<br />{o.shipping_address.phone}</address>}{o.gstin && <p className="mt-2">GSTIN {o.gstin}</p>}</div></aside>
      </div>
    </div>
  );
}
