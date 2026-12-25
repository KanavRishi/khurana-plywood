"use client";
import { Heart, Minus, Plus } from "lucide-react";
import { useRouter } from "next/navigation";
import { useEffect, useMemo, useState } from "react";
import { api, ApiError } from "@/lib/api";
import { day, plain, rupees } from "@/lib/format";
import type { Card, Cart, Product, Review, Variant } from "@/lib/types";
import { MaterialArt, PlyEdge, plies } from "./art";
import { Alert, Area, Crumbs, Field, Row, Stars, useUnit } from "./bits";
import { whatsappUrl } from "./chrome";
import { Link, useShop } from "./ctx";

export function Qty({ value, onChange, step = 1, label }: { value: string; onChange: (v: string) => void; step?: number; label: string }) {
  const bump = (d: number) => onChange(String(Math.max(step, Math.round((Number(value || 0) + d) * 1000) / 1000)));
  return <div className="flex w-fit items-stretch border border-[#b9b3a5] bg-white" role="group" aria-label={label}><button type="button" className="w-11" aria-label={`${label} -`} onClick={() => bump(-1)}><Minus size={16} className="mx-auto" /></button><input aria-label={label} inputMode="decimal" className="h-11 w-16 border-x text-center text-lg" value={value} onChange={(e) => /^\d{0,6}(\.\d{0,3})?$/.test(e.target.value) && onChange(e.target.value)} /><button type="button" className="w-11" aria-label={`${label} +`} onClick={() => bump(1)}><Plus size={16} className="mx-auto" /></button></div>;
}

export function ProductView({ product: p, bought_together, complementary, similar, reviews, initial }: { product: Product; bought_together: Card[]; complementary: Card[]; similar: Card[]; reviews: Review[]; initial?: number }) {
  const { t, href, setCart, toast, wish, toggleWish, boot, user, locale } = useShop();
  const unit = useUnit();
  const router = useRouter();
  const first = p.variants.find((v) => v.id === initial) ?? p.variants.find((v) => ["18", "19"].includes(v.attributes.thickness) && v.stock !== "out") ?? p.variants.find((v) => v.stock !== "out") ?? p.variants[0];
  const [sel, setSel] = useState<Record<string, string>>(first.attributes);
  const v: Variant | undefined = p.variants.find((x) => p.axes.every((a) => (x.attributes[a.code] ?? "") === (sel[a.code] ?? "")));
  const [u, setU] = useState(p.base_unit);
  const [qty, setQty] = useState("1");
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState("");
  const [shot, setShot] = useState(0);
  const [recent, setRecent] = useState<Card[]>([]);
  useEffect(() => {
    try {
      const ids: number[] = JSON.parse(localStorage.getItem("kp_seen") ?? "[]");
      const others = ids.filter((i) => i !== p.id).slice(0, 4);
      localStorage.setItem("kp_seen", JSON.stringify([p.id, ...ids.filter((i) => i !== p.id)].slice(0, 12)));
      if (others.length) api<{ data: Card[] }>(`/products/by-ids?ids=${others.join(",")}`).then((d) => setRecent(d.data)).catch(() => {});
    } catch {}
  }, [p.id]);
  const choose = (code: string, value: string) => {
    const want = { ...sel, [code]: value };
    // Keep the shopper's click; if the other choices do not go with it, move them to ones that do.
    const match = p.variants.find((x) => p.axes.every((a) => (x.attributes[a.code] ?? "") === (want[a.code] ?? ""))) ?? p.variants.filter((x) => x.attributes[code] === value).sort((a, b) => p.axes.filter((x) => b.attributes[x.code] === want[x.code]).length - p.axes.filter((x) => a.attributes[x.code] === want[x.code]).length)[0];
    setSel(match ? match.attributes : want); setErr("");
  };
  const pack = v?.units.find((x) => x.unit === u) ?? v?.units[0];
  const base = Number(qty || 0) * Number(pack?.factor ?? 1);
  const w = v?.pricing.wholesale;
  const trade = !!w && base >= Number(w.min_quantity);
  const each = pack && v ? (trade ? Number(w!.price) * Number(pack.factor) : Number(pack.price)) : 0;
  const mm = Number(v?.attributes.thickness) || 18;
  const imgs = [...p.images].sort((a, b) => Number(b.variant_id === v?.id) - Number(a.variant_id === v?.id));
  const add = async (buy: boolean) => {
    if (!v) return;
    setBusy(true); setErr("");
    try { setCart(await api<Cart>("/cart/items", { body: { variant_id: v.id, quantity: qty || "0", unit: pack?.unit } })); buy ? router.push(href("/checkout")) : toast({ text: t("added"), href: href("/cart"), action: t("viewCart") }); }
    catch (e) { setErr((e as ApiError).fields?.quantity ?? (e as Error).message); }
    finally { setBusy(false); }
  };
  const stockText = !v ? "" : v.stock === "out" ? t("outOfStock") : v.stock === "low" ? t("onlyLeft", { n: v.left! }) : t("inStock");
  const sheet = p.art.material === "ply";
  const wa = boot.settings.whatsapp;
  const info = <>
        {p.description && <section className="mt-10"><h2 className="text-2xl">{t("about")}</h2><div className="mt-3 max-w-[62ch] space-y-3 text-[1.05rem]">{p.description.split(/\n\n+/).map((x, i) => <p key={i}>{x}</p>)}</div></section>}
        <section className="mt-10"><h2 className="text-2xl">{t("specs")}</h2><table className="table mt-3"><tbody>{[...p.specs, ...(v?.weight_kg ? [{ name: t("weight"), value: `${v.weight_kg} kg` }] : []), ...(v ? [{ name: t("sku"), value: v.sku }] : []), ...(p.hsn_code ? [{ name: t("hsn"), value: p.hsn_code }] : []), { name: t("gstRate"), value: `${p.gst_rate}%` }].map((s) => <tr key={s.name}><th scope="row" className="w-2/5 !whitespace-normal">{s.name}</th><td>{s.value}</td></tr>)}</tbody></table></section>
  </>;
  return (
    <>
      <Crumbs items={p.breadcrumbs} last={p.name} />
      <div className="wrap mt-5 grid gap-8 lg:grid-cols-[minmax(0,7fr)_minmax(0,5fr)] lg:gap-12">
        <div>
          {imgs.length ? <><img src={imgs[Math.min(shot, imgs.length - 1)].url} alt={imgs[Math.min(shot, imgs.length - 1)].alt} className="aspect-[5/4] w-full bg-white object-contain" />{imgs.length > 1 && <ul className="mt-3 flex gap-2 overflow-auto">{imgs.map((i, n) => <li key={i.url}><button onClick={() => setShot(n)} aria-current={n === shot} className={`border-2 ${n === shot ? "border-forest" : "border-transparent"}`}><img src={i.url} alt={i.alt} className="h-16 w-20 object-cover" /></button></li>)}</ul>}</> : <MaterialArt art={p.art} mm={mm} className="aspect-[5/4] w-full" title={p.name} />}
          <div className="hidden lg:block">{info}</div>
        </div>
        <div>
          {p.brand && <Link href={`/shop?brand=${p.brand.slug}`} className="link">{p.brand.name}</Link>}
          <h1 className="mt-1 text-[2.3rem]">{p.name}</h1>
          {p.rating_count > 0 && <a href="#reviews" className="mt-1 flex items-center gap-2"><Stars value={p.rating} />{p.rating} ({p.rating_count})</a>}
          <p className="mt-2 text-[1.05rem]">{p.summary}</p>
          {v ? <div className="mt-5"><p><span className="text-[2.1rem] font-semibold leading-none">{rupees(each)}</span> <span className="text-soft">{t("per", { u: unit(pack!.unit) })}</span></p>
            <p className="mt-1.5 text-soft">{t("mrp")} <s>{rupees(Number(v.pricing.mrp) * Number(pack!.factor))}</s>{v.pricing.percent_off > 0 && !trade && <span className="ml-2 font-semibold text-walnut">{t("off", { n: v.pricing.percent_off })}</span>}{v.pricing.per_sqft && <span className="ml-3">{rupees(v.pricing.per_sqft)} {t("perSqft").toLowerCase()}</span>}<br />{t("inclGst")}{v.pricing.label && !trade && `. ${v.pricing.label}`}</p>
            {w && <p className="mt-3 border-l-4 border-good bg-white px-4 py-2.5"><strong className="font-semibold">{t("yourTrade")}: {rupees(w.price)}</strong> {t("fromQty", { n: `${w.min_quantity} ${unit(p.base_unit)}` })}</p>}</div> : <div className="mt-5"><Alert tone="note">{t("notCombo")}</Alert></div>}

          {p.axes.map((a) => (
            <fieldset key={a.code} className="mt-6"><legend className="label">{a.name}: <span className="font-normal">{sel[a.code]} {a.unit}</span></legend>
              {a.code === "thickness" && sheet ? <div className="flex flex-wrap items-end gap-2">{a.values.map((x) => { const on = sel[a.code] === x, h = Math.round(Number(x) * 1.7); return <button type="button" key={x} aria-pressed={on} onClick={() => choose(a.code, x)} className={`flex w-[72px] flex-col items-stretch justify-end gap-1.5 border bg-white p-1.5 pt-2 ${on ? "border-forest outline-2 outline-forest" : "border-[#b9b3a5] hover:border-forest"}`}><svg width="100%" height={h} viewBox={`0 0 60 ${h}`} preserveAspectRatio="none" aria-hidden="true"><PlyEdge mm={Number(x)} w={60} h={h} color={p.art.swatch ?? "#d8b98a"} seed={p.id} /></svg><span className="text-center leading-tight">{x} mm</span></button>; })}</div>
                : <div className="flex flex-wrap gap-2">{a.values.map((x) => { const on = sel[a.code] === x; const fits = p.variants.some((y) => y.attributes[a.code] === x && p.axes.every((b) => b.code === a.code || y.attributes[b.code] === sel[b.code])); return <button type="button" key={x} aria-pressed={on} onClick={() => choose(a.code, x)} className={`min-h-11 border bg-white px-4 ${on ? "border-forest outline-2 outline-forest" : fits ? "border-[#b9b3a5] hover:border-forest" : "border-dashed border-[#b9b3a5] text-soft"}`}>{x}{a.unit ? ` ${a.unit}` : ""}</button>; })}</div>}
            </fieldset>
          ))}
          {v && v.units.length > 1 && <fieldset className="mt-5"><legend className="label">{t("sellBy")}</legend><div className="flex flex-wrap gap-2">{v.units.map((x) => <button type="button" key={x.unit} aria-pressed={pack?.unit === x.unit} onClick={() => setU(x.unit)} className={`min-h-11 border bg-white px-4 text-left ${pack?.unit === x.unit ? "border-forest outline-2 outline-forest" : "border-[#b9b3a5]"}`}>{unit(x.unit)}{x.factor !== "1" && <span className="text-soft"> ({t("unitHolds", { n: x.factor, u: unit(p.base_unit) })})</span>}</button>)}</div></fieldset>}
          {v && v.tiers.length > 0 && <div className="mt-5"><p className="label">{t("volume")}</p><ul className="text-soft">{v.tiers.map((x) => <li key={x.min}>{t("tierLine", { n: `${x.min} ${unit(p.base_unit)}`, p: x.percent })}</li>)}</ul></div>}

          <div className="mt-6 flex flex-wrap items-end gap-4"><div><span className="label">{t("quantity")}</span><Qty label={t("quantity")} value={qty} onChange={setQty} step={["kg", "sqft", "sqm"].includes(pack?.unit ?? "") ? 0.5 : 1} /></div><p className={`pb-2.5 font-semibold ${v?.stock === "out" ? "text-bad" : v?.stock === "low" ? "text-warn" : "text-good"}`}>{stockText}</p></div>
          {err && <div className="mt-3"><Alert>{err}</Alert></div>}
          <div className="mt-4 flex flex-wrap gap-3"><button className="btn btn-main min-w-40 flex-1" disabled={busy || !v || v.stock === "out"} onClick={() => add(false)}>{t("addToCart")}</button><button className="btn btn-line min-w-32 flex-1" disabled={busy || !v || v.stock === "out"} onClick={() => add(true)}>{t("buyNow")}</button><button className="btn btn-line !px-3" aria-pressed={wish.includes(p.id)} aria-label={t(wish.includes(p.id) ? "removeWish" : "addWish")} onClick={() => toggleWish(p.id)}><Heart size={20} className={wish.includes(p.id) ? "fill-walnut text-walnut" : ""} /></button></div>
          {wa && <a className="link mt-4 inline-block" target="_blank" rel="noreferrer" href={whatsappUrl(wa, t("waProduct", { p: `${p.name} ${v?.label ?? ""} (${v?.sku ?? ""})` }))}>{t("whatsapp")}</a>}
          <DeliveryCheck />
          {p.allow_custom_size && <div className="mt-5 border-t pt-4"><p className="font-semibold">{t("customSize")}</p><p className="text-soft">{t("customBody")}</p><Link href={`/quote?item=${encodeURIComponent(`${p.name} ${v?.attributes.thickness ? v.attributes.thickness + " mm" : ""}`.trim())}`} className="link mt-1 inline-block">{t("getQuote")}</Link></div>}
        </div>
      </div>
      <div className="wrap lg:hidden">{info}</div>
      {p.variants.length > 1 && <section className="wrap mt-14"><h2 className="text-2xl">{t("compare")}</h2><div className="panel mt-4 overflow-auto"><table className="table"><thead><tr>{p.axes.map((a) => <th key={a.code}>{a.name}</th>)}<th>{t("sku")}</th><th className="num">{t("price")}</th>{p.variants.some((x) => x.pricing.per_sqft) && <th className="num">{t("perSqft")}</th>}{p.variants.some((x) => x.weight_kg) && <th className="num">{t("weight")}</th>}<th>{t("stock")}</th><th /></tr></thead>
        <tbody>{p.variants.map((x) => <tr key={x.id} className={x.id === v?.id ? "bg-sand" : ""}>{p.axes.map((a) => <td key={a.code} className="whitespace-nowrap">{a.code === "thickness" && sheet && <svg width="44" height={Number(x.attributes.thickness) * 0.9} className="mr-3 inline-block align-middle" aria-hidden="true"><PlyEdge mm={Number(x.attributes.thickness)} w={44} h={Number(x.attributes.thickness) * 0.9} color={p.art.swatch ?? "#d8b98a"} seed={p.id} /></svg>}{x.attributes[a.code]} {x.attributes[a.code] && a.unit}</td>)}<td className="text-soft">{x.sku}</td><td className="num font-semibold">{rupees(x.pricing.wholesale?.price ?? x.pricing.price)}</td>{p.variants.some((y) => y.pricing.per_sqft) && <td className="num">{x.pricing.per_sqft && rupees(x.pricing.per_sqft)}</td>}{p.variants.some((y) => y.weight_kg) && <td className="num">{x.weight_kg && `${plain(x.weight_kg)} kg`}</td>}<td className={x.stock === "out" ? "text-bad" : x.stock === "low" ? "text-warn" : "text-good"}>{t(x.stock === "out" ? "outOfStock" : x.stock === "low" ? "onlyLeft" : "inStock", { n: x.left ?? "" })}</td><td className="num"><button className="link" onClick={() => { setSel(x.attributes); scrollTo({ top: 0, behavior: "smooth" }); }}>{t("choose")}</button></td></tr>)}</tbody></table></div></section>}
      <Row title={t("boughtTogether")} items={bought_together} />
      <Row title={t("goesWith")} items={complementary} />
      <section id="reviews" className="wrap mt-16"><h2 className="text-[1.7rem]">{t("reviews")}</h2>{reviews.length ? <ul className="mt-4 grid gap-6 md:grid-cols-2">{reviews.map((r, i) => <li key={i} className="border-t pt-4"><Stars value={r.rating} />{r.title && <p className="font-semibold">{r.title}</p>}<p>{r.body}</p><p className="mt-1 text-sm text-soft">{r.name}{r.verified && `, ${t("verified")}`}{r.date && `, ${day(r.date, locale)}`}</p></li>)}</ul> : <p className="mt-2 text-soft">{t("noReviews")}</p>}{user && <ReviewForm id={p.id} />}</section>
      <Row title={t("similar")} items={similar} />
      <Row title={t("recentlyViewed")} items={recent} />
    </>
  );
}
export { plies };

function DeliveryCheck() {
  const { t } = useShop();
  const [pin, setPin] = useState("");
  const [r, setR] = useState<{ serviceable: boolean; charge: string; free_above: string | null; days: [number, number] } | null>(null);
  const [err, setErr] = useState("");
  return <form className="mt-6 border-t pt-4" onSubmit={async (e) => { e.preventDefault(); setErr(""); setR(null); try { setR(await api(`/delivery?pincode=${encodeURIComponent(pin)}`)); } catch (x) { setErr((x as ApiError).fields?.pincode ? t("checkThis") : (x as Error).message); } }}>
    <div className="flex max-w-xs items-end gap-2"><Field label={t("checkDelivery")} className="flex-1" value={pin} onChange={(e) => setPin(e.target.value.replace(/\D/g, ""))} inputMode="numeric" maxLength={6} placeholder={t("pincode")} required /><button className="btn btn-line">{t("check")}</button></div>
    <p aria-live="polite" className={`mt-2 ${err ? "text-bad" : ""}`}>{err || (r && (r.serviceable ? `${t("deliversIn", { a: r.days[0], b: r.days[1], c: rupees(r.charge) })}${r.free_above ? ` (${t("freeOver", { x: rupees(r.free_above) })})` : ""}` : t("notServed")))}</p></form>;
}

function ReviewForm({ id }: { id: number }) {
  const { t } = useShop();
  const [open, setOpen] = useState(false), [rating, setRating] = useState(5), [body, setBody] = useState(""), [msg, setMsg] = useState<["good" | "bad", string] | null>(null);
  const stars = useMemo(() => [5, 4, 3, 2, 1], []);
  if (msg?.[0] === "good") return <div className="mt-4"><Alert tone="good">{msg[1]}</Alert></div>;
  if (!open) return <button className="btn btn-line mt-4" onClick={() => setOpen(true)}>{t("writeReview")}</button>;
  return <form className="mt-4 max-w-lg space-y-4" onSubmit={async (e) => { e.preventDefault(); try { await api(`/products/${id}/reviews`, { body: { rating, body } }); setMsg(["good", t("reviewThanks")]); } catch (x) { setMsg(["bad", (x as Error).message]); } }}>
    <fieldset><legend className="label">{t("rating")}</legend><div className="flex gap-3">{stars.map((n) => <label key={n} className="flex min-h-11 items-center gap-1"><input type="radio" name="r" checked={rating === n} onChange={() => setRating(n)} className="accent-forest" />{n}</label>)}</div></fieldset>
    <Area label={t("yourReview")} value={body} onChange={(e) => setBody(e.target.value)} maxLength={2000} />{msg && <Alert>{msg[1]}</Alert>}<button className="btn btn-main">{t("sendReview")}</button></form>;
}
