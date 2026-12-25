"use client";
import { Heart, Star } from "lucide-react";
import { useId, type InputHTMLAttributes, type ReactNode } from "react";
import { rupees } from "@/lib/format";
import type { Key } from "@/lib/i18n";
import type { Address, Card } from "@/lib/types";
import { MaterialArt } from "./art";
import { Link, useShop } from "./ctx";

export function Stars({ value, size = 16 }: { value: number; size?: number }) {
  return <span role="img" aria-label={`${value} / 5`} className="inline-flex">{[1, 2, 3, 4, 5].map((i) => <Star key={i} size={size} className={i <= Math.round(value) ? "fill-gold text-walnut" : "text-[#b9b3a5]"} strokeWidth={1.2} />)}</span>;
}
export const useUnit = () => { const { t } = useShop(); return (u: string) => t(`u_${u}` as Key); };

export function ProductCard({ p }: { p: Card }) {
  const { t, wish, toggleWish } = useShop();
  const unit = useUnit();
  const mm = p.thicknesses.length ? Number(p.thicknesses.includes("18") ? 18 : p.thicknesses[Math.floor(p.thicknesses.length / 2)]) : 18;
  const on = wish.includes(p.id);
  return (
    <article className="group relative flex flex-col">
      <Link href={`/p/${p.slug}`} className="block overflow-hidden bg-sand" tabIndex={-1} aria-hidden="true">{p.image ? <img src={p.image} alt="" loading="lazy" className="aspect-[16/13] w-full object-cover" /> : <MaterialArt art={p.art} mm={mm} className="aspect-[16/13] w-full" />}</Link>
      <button onClick={() => toggleWish(p.id)} aria-pressed={on} aria-label={`${t(on ? "removeWish" : "addWish")}: ${p.name}`} className="absolute right-1.5 top-1.5 flex h-11 w-11 items-center justify-center text-forest"><Heart size={21} className={on ? "fill-walnut text-walnut" : "fill-white/80"} /></button>
      <div className="flex flex-1 flex-col pt-3">
        <h3 className="text-[1.08rem] !leading-snug"><Link href={`/p/${p.slug}`} className="after:absolute after:inset-0 after:bottom-0 hover:underline">{p.name}</Link></h3>
        <p className="mt-0.5 text-[.92rem] text-soft">{p.thicknesses.length > 1 ? `${p.thicknesses[0]}–${p.thicknesses[p.thicknesses.length - 1]} mm` : p.variant_count > 1 ? t("sizesCount", { n: p.variant_count }) : p.category}</p>
        {p.rating_count > 0 && <p className="mt-1 flex items-center gap-1.5 text-sm"><Stars value={p.rating} size={14} />({p.rating_count})</p>}
        {p.price && <p className="mt-auto pt-2">{p.price_varies && <span className="text-[.92rem] text-soft">{t("fromPrice")} </span>}<span className="text-lg font-semibold">{rupees(p.price.wholesale?.price ?? p.price.price)}</span><span className="text-[.92rem] text-soft"> {t("per", { u: unit(p.base_unit) })}</span></p>}
        {p.price && (p.price.wholesale ? <p className="text-[.92rem] text-good">{t("yourTrade")}, {t("fromQty", { n: p.price.wholesale.min_quantity })}</p> : p.price.label && <p className="text-[.92rem] text-walnut">{p.price.label}, {t("off", { n: p.price.percent_off })}</p>)}
        {!p.in_stock && <p className="text-[.92rem] text-bad">{t("outOfStock")}</p>}
      </div>
    </article>
  );
}
export function Grid({ items, cols = 4 }: { items: Card[]; cols?: 3 | 4 }) { return <div className={`grid grid-cols-2 gap-x-4 gap-y-9 md:grid-cols-3 md:gap-x-6 ${cols === 4 ? "lg:grid-cols-4" : ""}`}>{items.map((p) => <ProductCard key={p.id} p={p} />)}</div>; }

export function Row({ title, items, href }: { title: string; items: Card[]; href?: string }) {
  const { t } = useShop();
  if (!items.length) return null;
  return <section className="wrap mt-16"><div className="mb-5 flex items-baseline justify-between gap-4"><h2 className="text-[1.7rem]">{title}</h2>{href && <Link href={href} className="link shrink-0">{t("viewAll")}</Link>}</div><Grid items={items} /></section>;
}

export function Field({ label, error, hint, className = "", ...p }: { label: string; error?: string; hint?: string; className?: string } & InputHTMLAttributes<HTMLInputElement>) {
  const id = useId();
  return <div className={className}><label className="label" htmlFor={id}>{label}</label><input id={id} className="field" aria-invalid={!!error} aria-describedby={error || hint ? `${id}h` : undefined} {...p} />{(error || hint) && <p id={`${id}h`} className={`mt-1 text-sm ${error ? "text-bad" : "text-soft"}`}>{error || hint}</p>}</div>;
}
export function Select({ label, error, className = "", children, ...p }: { label: string; error?: string; className?: string; children: ReactNode } & React.SelectHTMLAttributes<HTMLSelectElement>) {
  const id = useId();
  return <div className={className}><label className="label" htmlFor={id}>{label}</label><select id={id} className="field" aria-invalid={!!error} {...p}>{children}</select>{error && <p className="mt-1 text-sm text-bad">{error}</p>}</div>;
}
export function Area({ label, className = "", ...p }: { label: string; className?: string } & React.TextareaHTMLAttributes<HTMLTextAreaElement>) {
  const id = useId();
  return <div className={className}><label className="label" htmlFor={id}>{label}</label><textarea id={id} rows={3} className="field" {...p} /></div>;
}
export function Alert({ children, tone = "bad" }: { children: ReactNode; tone?: "bad" | "good" | "note" }) {
  return children ? <div role={tone === "bad" ? "alert" : "status"} className={`border-l-4 bg-white px-4 py-3 ${tone === "bad" ? "border-bad text-bad" : tone === "good" ? "border-good" : "border-gold"}`}>{children}</div> : null;
}

const STATES = ["Andaman and Nicobar Islands", "Andhra Pradesh", "Arunachal Pradesh", "Assam", "Bihar", "Chandigarh", "Chhattisgarh", "Dadra and Nagar Haveli and Daman and Diu", "Delhi", "Goa", "Gujarat", "Haryana", "Himachal Pradesh", "Jammu and Kashmir", "Jharkhand", "Karnataka", "Kerala", "Ladakh", "Lakshadweep", "Madhya Pradesh", "Maharashtra", "Manipur", "Meghalaya", "Mizoram", "Nagaland", "Odisha", "Puducherry", "Punjab", "Rajasthan", "Sikkim", "Tamil Nadu", "Telangana", "Tripura", "Uttar Pradesh", "Uttarakhand", "West Bengal"];
export const emptyAddress: Address = { name: "", phone: "", line1: "", line2: "", city: "", state: "", pincode: "" };
export function AddressForm({ value, onChange, errors = {}, prefix }: { value: Address; onChange: (a: Address) => void; errors?: Record<string, string>; prefix: string }) {
  const { t } = useShop();
  const f = (k: keyof Address) => ({ value: (value[k] as string) ?? "", onChange: (e: { target: { value: string } }) => onChange({ ...value, [k]: e.target.value }), error: errors[`${prefix}.${k}`] });
  return <div className="grid gap-4 sm:grid-cols-2">
    <Field label={t("name")} autoComplete="name" required maxLength={120} {...f("name")} /><Field label={t("phone")} type="tel" inputMode="tel" autoComplete="tel" required {...f("phone")} />
    <Field className="sm:col-span-2" label={t("line1")} autoComplete="address-line1" required maxLength={200} {...f("line1")} /><Field className="sm:col-span-2" label={t("line2")} autoComplete="address-line2" maxLength={200} {...f("line2")} />
    <Field label={t("pincode")} inputMode="numeric" autoComplete="postal-code" pattern="[1-9][0-9]{5}" maxLength={6} required {...f("pincode")} /><Field label={t("city")} autoComplete="address-level2" required maxLength={80} {...f("city")} />
    <Select label={t("state")} autoComplete="address-level1" required className="sm:col-span-2" {...f("state")}><option value="">{t("choose")}</option>{STATES.map((s) => <option key={s}>{s}</option>)}</Select>
  </div>;
}

export function Empty({ title, body, children }: { title: string; body?: string; children?: ReactNode }) { return <div className="py-14"><h2 className="text-2xl">{title}</h2>{body && <p className="mt-2 max-w-lg text-soft">{body}</p>}{children && <div className="mt-6 flex flex-wrap gap-3">{children}</div>}</div>; }
export function NotFoundBody() { const { t } = useShop(); return <div className="wrap"><Empty title={t("notFound")} body={t("notFoundBody")}><Link className="btn btn-main" href="/shop">{t("shopAll")}</Link><Link className="btn btn-line" href="/contact">{t("contact")}</Link></Empty></div>; }
export function Crumbs({ items, last }: { items: { name: string; slug: string }[]; last?: string }) {
  const { t } = useShop();
  return <nav aria-label="Breadcrumb" className="wrap pt-5 text-[.94rem] text-soft"><ol className="flex flex-wrap gap-x-2"><li><Link href="/" className="hover:underline">{t("home")}</Link></li>{items.map((c, i) => <li key={c.slug} className="before:mr-2 before:content-['/']">{!last && i === items.length - 1 ? <span aria-current="page">{c.name}</span> : <Link href={`/c/${c.slug}`} className="hover:underline">{c.name}</Link>}</li>)}{last && <li className="before:mr-2 before:content-['/']" aria-current="page">{last}</li>}</ol></nav>;
}
