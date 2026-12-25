"use client";
import { useEffect, useState } from "react";
import { api } from "@/lib/api";
import { rupees } from "@/lib/format";
import type { Cart, CartLine } from "@/lib/types";
import { MaterialArt } from "./art";
import { Alert, Empty, useUnit } from "./bits";
import { Link, useShop } from "./ctx";
import { useSubmit } from "./form";
import { Qty } from "./product";
import { Totals } from "./totals";

export function CartView() {
  const { t, cart, setCart, locale } = useShop();
  const s = useSubmit();
  const [code, setCode] = useState("");
  useEffect(() => { api<Cart>("/cart").then(setCart).catch((e) => s.setError(e.message)); }, []); // eslint-disable-line react-hooks/exhaustive-deps
  if (!cart) return <div className="wrap py-12">{s.error ? <Alert>{s.error}</Alert> : <div className="skeleton h-64" aria-label={t("loading")} />}</div>;
  if (!cart.lines.length && !cart.saved.length) return <div className="wrap"><Empty title={t("cartEmpty")} body={t("cartEmptyBody")}><Link href="/c/plywood" className="btn btn-main">{t("seePlywood")}</Link><Link href="/bulk-order" className="btn btn-line">{t("bulkOrder")}</Link></Empty></div>;
  return (
    <div className="wrap py-8">
      <h1 className="text-[2.2rem]">{t("cart")}</h1>
      <div className="mt-5 grid gap-10 lg:grid-cols-[1fr_360px]">
        <div>
          {s.error && <div className="mb-4"><Alert>{s.error}</Alert></div>}
          {cart.lines.length ? <ul className="divide-y border-y">{cart.lines.map((l) => <Line key={`${l.id}-${l.quantity}`} l={l} issue={cart.issues.find((i) => i.item_id === l.id)} submit={s} />)}</ul> : <p className="border-y py-8 text-soft">{t("cartEmpty")}</p>}
          {cart.saved.length > 0 && <section className="mt-10"><h2 className="text-2xl">{t("savedForLater")}</h2><ul className="mt-3 divide-y border-y">{cart.saved.map((l) => <li key={l.id} className="flex flex-wrap items-center gap-4 py-4"><div className="min-w-0 flex-1"><p className="font-semibold">{l.name}</p><p className="text-soft">{l.label}{l.unavailable && `. ${t("unavailable")}`}</p></div>{!l.unavailable && <><span>{rupees(l.price)}</span><button className="btn btn-line btn-sm" onClick={() => s.run(async () => setCart(await api(`/cart/items/${l.id}`, { method: "PATCH", body: { saved_for_later: false } })))}>{t("moveToCart")}</button></>}<button className="link" onClick={() => s.run(async () => setCart(await api(`/cart/items/${l.id}`, { method: "DELETE" })))}>{t("remove")}</button></li>)}</ul></section>}
        </div>
        {cart.lines.length > 0 && <aside className="panel h-fit p-5 lg:sticky lg:top-4"><h2 className="mb-3 text-xl">{t("summary")}</h2>
          <form className="mb-4 flex gap-2" onSubmit={(e) => { e.preventDefault(); s.run(async () => { setCart(await api("/cart/coupon", { body: { code } })); setCode(""); }); }}><input aria-label={t("coupon")} placeholder={t("coupon")} className="field uppercase placeholder:normal-case" value={code} onChange={(e) => setCode(e.target.value)} maxLength={40} /><button className="btn btn-line" disabled={!code || s.busy}>{t("apply")}</button></form>
          {cart.coupon && <p className="mb-3 text-good">{cart.coupon} <button className="link ml-2" onClick={() => s.run(async () => setCart(await api("/cart/coupon", { body: { code: "" } })))}>{t("remove")}</button></p>}
          {cart.coupon_error && <div className="mb-3"><Alert>{locale === "en" ? cart.coupon_error : t("checkThis")}</Alert></div>}
          <Totals c={cart} />
          {cart.issues.length ? <button className="btn btn-main mt-5 w-full" disabled>{t("goCheckout")}</button> : <Link href="/checkout" className="btn btn-main mt-5 w-full">{t("goCheckout")}</Link>}
        </aside>}
      </div>
    </div>
  );
}

function Line({ l, issue, submit }: { l: CartLine; issue?: Cart["issues"][number]; submit: ReturnType<typeof useSubmit> }) {
  const { t, setCart } = useShop();
  const unit = useUnit();
  const [q, setQ] = useState(l.quantity);
  useEffect(() => {
    if (q === l.quantity || !Number(q)) return;
    const id = setTimeout(() => submit.run(async () => { try { setCart(await api(`/cart/items/${l.id}`, { method: "PATCH", body: { quantity: q } })); } catch (e) { setQ(l.quantity); throw e; } }), 450);
    return () => clearTimeout(id);
  }, [q]); // eslint-disable-line react-hooks/exhaustive-deps
  const patch = (body: object) => submit.run(async () => setCart(await api(`/cart/items/${l.id}`, { method: "PATCH", body })));
  return (
    <li className="grid grid-cols-[84px_1fr] gap-4 py-5 sm:grid-cols-[120px_1fr_auto]">
      <Link href={`/p/${l.slug}?v=${l.variant_id}`} tabIndex={-1} aria-hidden="true">{l.image ? <img src={l.image} alt="" className="aspect-[5/4] w-full object-cover" /> : <MaterialArt art={l.art} mm={parseFloat(l.label) || 18} className="aspect-[5/4] w-full" />}</Link>
      <div className="min-w-0"><Link href={`/p/${l.slug}?v=${l.variant_id}`} className="text-lg font-semibold leading-snug hover:underline">{l.name}</Link><p className="text-soft">{l.label}</p>
        <p className="mt-1">{rupees(l.price)} {t("per", { u: unit(l.unit) })}{Number(l.mrp) > Number(l.price) && <s className="ml-2 text-soft">{rupees(l.mrp)}</s>}</p>
        {l.discount_label && <p className="text-sm text-walnut">{l.discount_label}</p>}
        {l.source !== "retail" ? <p className="text-sm text-good">{t("tradePriceOn")}</p> : l.wholesale_moq && <p className="text-sm text-soft">{t("moqHint", { n: `${l.wholesale_moq}` })}</p>}
        {issue && <p className="mt-1 font-semibold text-bad">{Number(issue.available) > 0 ? t("onlyLeft", { n: issue.available! }) : t("outOfStock")}</p>}
        <div className="mt-3 flex flex-wrap items-center gap-x-5 gap-y-2"><Qty label={`${t("quantity")}: ${l.name}`} value={q} onChange={setQ} /><button className="link" onClick={() => patch({ saved_for_later: true })}>{t("saveLater")}</button><button className="link" onClick={() => submit.run(async () => setCart(await api(`/cart/items/${l.id}`, { method: "DELETE" })))}>{t("remove")}</button></div></div>
      <p className="col-start-2 text-xl font-semibold sm:col-start-auto">{rupees(l.total)}</p>
    </li>
  );
}
