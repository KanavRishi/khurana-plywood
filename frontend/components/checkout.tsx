"use client";
import { useRouter } from "next/navigation";
import { useEffect, useMemo, useRef, useState, type ReactNode } from "react";
import { api, ApiError } from "@/lib/api";
import { rupees } from "@/lib/format";
import type { Address, Cart } from "@/lib/types";
import { AddressForm, Alert, Area, Empty, emptyAddress, Field } from "./bits";
import { Link, useShop } from "./ctx";
import { useSubmit } from "./form";
import { payOnline } from "./pay";
import { Totals } from "./totals";

export type Quoted = { token: string; total: number; delivery: number; customer: { name: string; email: string; phone: string } };

/** Checkout for the cart, or for accepting a quotation when `quote` is given. */
export function Checkout({ quote }: { quote?: Quoted }) {
  const { t, boot, user, ready, href, reload, cart: ctxCart } = useShop();
  const st = boot.settings, router = useRouter(), s = useSubmit();
  const [cart, setCart] = useState<Cart | null>(null);
  const [who, setWho] = useState({ customer_name: quote?.customer.name ?? "", email: quote?.customer.email ?? "", phone: quote?.customer.phone ?? "" });
  const [ful, setFul] = useState<"delivery" | "pickup">("delivery");
  const [book, setBook] = useState<Address[]>([]);
  const [chosen, setChosen] = useState<number | "new">("new");
  const [addr, setAddr] = useState<Address>(emptyAddress);
  const [billOn, setBillOn] = useState(false);
  const [bill, setBill] = useState<Address>(emptyAddress);
  const [gst, setGst] = useState(false);
  const [biz, setBiz] = useState({ gstin: "", business_name: "" });
  const [notes, setNotes] = useState({ customer_note: "", delivery_instructions: "" });
  const [save, setSave] = useState(true);
  const [method, setMethod] = useState("");
  const key = useRef("");
  const top = useRef<HTMLDivElement>(null);
  useEffect(() => { key.current = crypto.randomUUID(); }, []);
  useEffect(() => {
    if (!user) return;
    setWho((w) => ({ customer_name: w.customer_name || user.name, email: w.email || user.email, phone: w.phone || user.phone || "" }));
    if (user.business) { setGst(true); setBiz({ gstin: user.business.gstin, business_name: user.business.legal_name }); }
    api<{ data: Address[] }>("/account/addresses").then((r) => { setBook(r.data); if (r.data[0]) setChosen(r.data[0].id!); }).catch(() => {});
  }, [user]);
  const ship: Address = chosen === "new" ? addr : book.find((b) => b.id === chosen) ?? addr;
  const pin = /^[1-9]\d{5}$/.test(ship.pincode) ? ship.pincode : "";
  useEffect(() => { if (quote || !ready) return; let live = true; api<Cart>(`/cart?fulfilment=${ful}${pin ? `&pincode=${pin}` : ""}`).then((c) => live && setCart(c)).catch((e) => live && s.setError(e.message)); return () => { live = false; }; }, [ful, pin, ready, quote, ctxCart]); // eslint-disable-line react-hooks/exhaustive-deps

  const total = quote ? quote.total - (ful === "pickup" ? quote.delivery : 0) : Number(cart?.total ?? 0);
  const b = user?.business;
  const free = b ? Number(b.credit_limit) - Number(b.credit_used) : 0;
  const methods = useMemo(() => {
    const m: { id: string; title: string; sub: string; off?: boolean }[] = [];
    if (st.online_payment) m.push({ id: "razorpay", title: t("payOnline"), sub: t("payOnlineSub") });
    if (user?.wholesale && Number(b?.credit_limit) > 0) m.push({ id: "credit", title: t("credit"), sub: t("creditSub", { x: rupees(Math.max(0, free)), d: b!.credit_days }), off: total > free });
    if (st.cod_enabled) m.push({ id: "cod", title: t("cod"), sub: st.cod_limit ? t("codSub", { x: rupees(st.cod_limit) }) : "", off: (!!st.cod_limit && total > Number(st.cod_limit)) || cart?.delivery.cod_allowed === false });
    if (st.bank_transfer_enabled) m.push({ id: "bank_transfer", title: t("bank"), sub: t("bankSub") });
    return m;
  }, [st, user, b, free, total, cart, t]);
  const pay = methods.find((m) => m.id === method && !m.off)?.id ?? methods.find((m) => !m.off)?.id ?? "";

  if (!quote && ready && cart && !cart.lines.length) return <div className="wrap"><Empty title={t("cartEmpty")} body={t("cartEmptyBody")}><Link href="/shop" className="btn btn-main">{t("shopAll")}</Link></Empty></div>;
  const blocked = !quote && (!cart || cart.issues.length > 0 || (ful === "delivery" && cart.delivery.serviceable === false));
  const strip = (a: Address) => ({ name: a.name, phone: a.phone, line1: a.line1, line2: a.line2 || null, city: a.city, state: a.state, pincode: a.pincode });

  const submit = () => s.run(async () => {
    try {
      const body = { idempotency_key: key.current, fulfilment: ful, payment_method: pay, ...(ful === "delivery" ? { shipping_address: strip(ship) } : {}), ...(billOn ? { billing_address: strip(bill) } : {}), ...(gst && biz.gstin ? { gstin: biz.gstin.trim().toUpperCase(), business_name: biz.business_name } : {}),
        customer_note: notes.customer_note || null, delivery_instructions: notes.delivery_instructions || null, ...(quote ? {} : { ...who, expected_total: cart!.total, save_address: !!user && chosen === "new" && save }) };
      const o = await api<{ token: string; needs_payment: boolean }>(quote ? `/quotes/${quote.token}/accept` : "/orders", { body });
      if (o.needs_payment) { try { await payOnline(o.token); } catch { /* the order page explains and offers another try */ } }
      router.push(href(`/order/${o.token}?new=1`));
      reload();
    } catch (e) {
      const x = e as ApiError;
      if (["total_changed", "cart_changed", "coupon"].includes(x.code ?? "") && !quote) { setCart(await api<Cart>(`/cart?fulfilment=${ful}${pin ? `&pincode=${pin}` : ""}`)); key.current = crypto.randomUUID(); if (x.code === "total_changed") throw new Error(t("totalChanged")); }
      top.current?.scrollIntoView({ block: "start" });
      if (Object.keys(x.fields ?? {}).length) x.message = t("checkFields") + (x.fields.gstin ? ` GSTIN: ${x.fields.gstin}` : "");
      throw x;
    }
  });
  const Box = ({ title, children }: { title: string; children: ReactNode }) => <section className="border-t py-6 first:border-t-0 first:pt-0"><h2 className="mb-4 text-xl">{title}</h2>{children}</section>;
  const radio = (on: boolean) => `flex cursor-pointer items-start gap-3 border bg-white p-3.5 ${on ? "border-forest outline-2 outline-forest" : "border-[#b9b3a5]"}`;
  return (
    <form className="wrap py-8" onSubmit={(e) => { e.preventDefault(); submit(); }}>
      <div ref={top} className="scroll-mt-4"><h1 className="text-[2.2rem]">{quote ? t("acceptQuote") : t("checkout")}</h1></div>
      {s.error && <div className="mt-4"><Alert>{s.error}</Alert></div>}
      <div className="mt-6 grid gap-10 lg:grid-cols-[1fr_370px]">
        <div>
          {!quote && Box({ title: t("yourDetails"), children: <>{ready && !user && <p className="mb-4"><Link href="/login?next=/checkout" className="link">{t("haveAccount")}</Link></p>}<div className="grid gap-4 sm:grid-cols-2"><Field className="sm:col-span-2" label={t("name")} autoComplete="name" required value={who.customer_name} onChange={(e) => setWho({ ...who, customer_name: e.target.value })} error={s.fields.customer_name} /><Field label={t("phone")} type="tel" autoComplete="tel" required value={who.phone} onChange={(e) => setWho({ ...who, phone: e.target.value })} error={s.fields.phone} /><Field label={t("email")} type="email" autoComplete="email" required value={who.email} onChange={(e) => setWho({ ...who, email: e.target.value })} error={s.fields.email} /></div></> })}
          {Box({ title: t("howGet"), children: <div className="grid gap-3 sm:grid-cols-2">{(["delivery", ...(st.pickup_enabled ? ["pickup"] : [])] as const).map((f) => <label key={f} className={radio(ful === f)}><input type="radio" name="ful" className="mt-1 accent-forest" checked={ful === f} onChange={() => setFul(f as "delivery")} /><span><span className="font-semibold">{t(f === "delivery" ? "deliver" : "pickup")}</span>{f === "pickup" && <span className="block text-soft">{st.address}</span>}</span></label>)}</div> })}
          {ful === "delivery" && Box({ title: t("address"), children: <>
            {book.length > 0 && <div className="mb-4 grid gap-3 sm:grid-cols-2">{book.map((a) => <label key={a.id} className={radio(chosen === a.id)}><input type="radio" name="addr" className="mt-1 accent-forest" checked={chosen === a.id} onChange={() => setChosen(a.id!)} /><span><span className="font-semibold">{a.name}</span><br />{a.line1}, {a.city}<br />{a.state} {a.pincode}</span></label>)}<label className={radio(chosen === "new")}><input type="radio" name="addr" className="mt-1 accent-forest" checked={chosen === "new"} onChange={() => setChosen("new")} />{t("newAddress")}</label></div>}
            {chosen === "new" && <><AddressForm prefix="shipping_address" value={addr} onChange={setAddr} errors={s.fields} />{user && <label className="mt-3 flex min-h-11 items-center gap-2.5"><input type="checkbox" className="h-[18px] w-[18px] accent-forest" checked={save} onChange={(e) => setSave(e.target.checked)} />{t("saveAddress")}</label>}</>}
            {cart?.delivery.serviceable === false && <div className="mt-3"><Alert>{t("notServed")}</Alert></div>}
            <Area className="mt-4" label={t("instructions")} maxLength={500} value={notes.delivery_instructions} onChange={(e) => setNotes({ ...notes, delivery_instructions: e.target.value })} /></> })}
          {Box({ title: t("billing"), children: <>
            <label className="flex min-h-11 items-center gap-2.5"><input type="checkbox" className="h-[18px] w-[18px] accent-forest" checked={billOn} onChange={(e) => setBillOn(e.target.checked)} />{t("billDifferent")}</label>{billOn && <div className="my-3"><AddressForm prefix="billing_address" value={bill} onChange={setBill} errors={s.fields} /></div>}
            <label className="flex min-h-11 items-center gap-2.5"><input type="checkbox" className="h-[18px] w-[18px] accent-forest" checked={gst} onChange={(e) => setGst(e.target.checked)} />{t("gstInvoice")}</label>{gst && <div className="mt-2 grid gap-4 sm:grid-cols-2"><Field label="GSTIN" required maxLength={15} className="[&_input]:uppercase" value={biz.gstin} onChange={(e) => setBiz({ ...biz, gstin: e.target.value })} error={s.fields.gstin} /><Field label={t("businessName")} required value={biz.business_name} onChange={(e) => setBiz({ ...biz, business_name: e.target.value })} error={s.fields.business_name} /></div>}
            <Area className="mt-3" label={t("notes")} maxLength={1000} value={notes.customer_note} onChange={(e) => setNotes({ ...notes, customer_note: e.target.value })} /></> })}
          {Box({ title: t("payment"), children: <div className="grid gap-3">{methods.map((m) => <label key={m.id} className={`${radio(pay === m.id)} ${m.off ? "opacity-55" : ""}`}><input type="radio" name="pay" className="mt-1 accent-forest" disabled={m.off} checked={pay === m.id} onChange={() => setMethod(m.id)} /><span><span className="font-semibold">{m.title}</span><span className="block text-soft">{m.sub}</span></span></label>)}</div> })}
        </div>
        <aside className="panel h-fit p-5 lg:sticky lg:top-4"><h2 className="mb-3 text-xl">{t("summary")}</h2>
          {quote ? <p className="flex items-baseline justify-between"><span className="text-lg font-semibold">{t("total")}</span><span className="text-2xl font-semibold">{rupees(total)}</span></p> : cart ? <><ul className="mb-3 divide-y border-b">{cart.lines.map((l) => <li key={l.id} className="flex justify-between gap-4 py-2"><span>{l.name}<br /><span className="text-sm text-soft">{l.label} × {l.quantity}</span>{cart.issues.some((i) => i.item_id === l.id) && <span className="block text-sm text-bad">{t("outOfStock")}</span>}</span><span>{rupees(l.total)}</span></li>)}</ul><Totals c={cart} checkout /></> : <div className="skeleton h-40" />}
          <button className="btn btn-main mt-5 w-full" disabled={s.busy || blocked || !pay || (ful === "delivery" && !quote && cart?.delivery.charge === null)}>{s.busy ? t("placing") : t("placeOrder")}</button>
        </aside>
      </div>
    </form>
  );
}
