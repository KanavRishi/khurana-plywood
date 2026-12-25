"use client";
import { SlidersHorizontal, X } from "lucide-react";
import { usePathname, useRouter, useSearchParams } from "next/navigation";
import { useMemo, useOptimistic, useState, useTransition, type ReactNode } from "react";
import { plain } from "@/lib/format";
import type { Card, Category, Crumb } from "@/lib/types";
import { Alert, Crumbs, Empty, Grid } from "./bits";
import { Link, useShop } from "./ctx";

export type Results = { data: Card[]; meta: { page: number; pages: number; total: number }; facets: { brands: { name: string; slug: string; count: number }[]; attributes: { code: string; name: string; unit: string | null; values: { value: string; count: number }[] }[]; price: { lo: string | null; hi: string | null } }; fuzzy: boolean; category: null | { name: string; slug: string; description: string | null; breadcrumbs: Crumb[] } };

export function Listing({ r, q, children }: { r: Results; q?: string; children?: Category[] }) {
  const { t } = useShop();
  const router = useRouter(), path = usePathname(), params = useSearchParams().toString();
  // Ticks appear at once, while the results load behind them.
  const [shown, show] = useOptimistic(params);
  const sp = useMemo(() => new URLSearchParams(shown), [shown]);
  const [busy, start] = useTransition();
  const [open, setOpen] = useState(false);
  const set = (changes: Record<string, string | null>) => {
    const p = new URLSearchParams(sp.toString());
    p.delete("page");
    for (const [k, v] of Object.entries(changes)) v ? p.set(k, v) : p.delete(k);
    start(() => { show(p.toString()); router.push(`${path}${p.size ? `?${p}` : ""}`, { scroll: "page" in changes }); });
  };
  const toggle = (key: string, value: string, sep: string) => { const cur = sp.get(key)?.split(sep).filter(Boolean) ?? []; set({ [key]: (cur.includes(value) ? cur.filter((x) => x !== value) : [...cur, value]).join(sep) || null }); };
  const active = [...sp.keys()].filter((k) => !["q", "sort", "page"].includes(k)).length;
  const clear = () => router.push(q ? `${path}?q=${encodeURIComponent(q)}` : path);
  const box = (key: string, value: string, label: ReactNode, count: number, sep: string) => <label key={value} className="flex min-h-9 items-center gap-2.5"><input type="checkbox" className="h-[18px] w-[18px] accent-forest" checked={(sp.get(key)?.split(sep) ?? []).includes(value)} onChange={() => toggle(key, value, sep)} /><span className="flex-1">{label}</span><span className="text-sm text-soft">{count}</span></label>;
  const group = (title: string, body: ReactNode, k: string) => <details key={k} open className="border-b py-3"><summary className="py-1 font-semibold">{title}</summary><div className="max-h-64 overflow-auto pt-1">{body}</div></details>;

  const filters = <>
    {children && children.length > 0 && <ul className="border-b pb-3">{children.map((c) => <li key={c.id}><Link href={`/c/${c.slug}`} className="flex justify-between py-1.5 hover:underline"><span>{c.name}</span><span className="text-sm text-soft">{c.product_count}</span></Link></li>)}</ul>}
    <label className="flex min-h-12 items-center gap-2.5 border-b"><input type="checkbox" className="h-[18px] w-[18px] accent-forest" checked={sp.get("in_stock") === "1"} onChange={(e) => set({ in_stock: e.target.checked ? "1" : null })} />{t("inStockOnly")}</label>
    {r.facets.attributes.filter((a) => a.values.length > 1).slice(0, 1).map((a) => group(a.name, a.values.map((v) => box(`attr[${a.code}]`, v.value, `${v.value} ${a.unit ?? ""}`, v.count, "|")), a.code))}
    {r.facets.brands.length > 1 && group(t("brand"), r.facets.brands.map((b) => box("brand", b.slug, b.name, b.count, ",")), "brand")}
    {group(t("price"), <form key={`${sp.get("min")}${sp.get("max")}`} className="flex items-end gap-2 pb-1" onSubmit={(e) => { e.preventDefault(); const f = new FormData(e.currentTarget); set({ min: String(f.get("min") || "") || null, max: String(f.get("max") || "") || null }); }}>
      {(["min", "max"] as const).map((k) => <label key={k} className="flex-1 text-sm">{t(k === "min" ? "from" : "to")}<input name={k} type="number" min="0" inputMode="numeric" defaultValue={sp.get(k) ?? ""} placeholder={plain(Math.round(Number((k === "min" ? r.facets.price.lo : r.facets.price.hi) ?? 0)))} className="field !min-h-10 !px-2" /></label>)}<button className="btn btn-line btn-sm !min-h-10">{t("apply")}</button></form>, "price")}
    {r.facets.attributes.filter((a) => a.values.length > 1).slice(1).map((a) => group(a.name, a.values.map((v) => box(`attr[${a.code}]`, v.value, `${v.value} ${a.unit ?? ""}`, v.count, "|")), a.code))}
    {group(t("rating"), [4, 3].map((n) => <label key={n} className="flex min-h-9 items-center gap-2.5"><input type="radio" name="rating" className="h-[18px] w-[18px] accent-forest" checked={sp.get("rating") === String(n)} onChange={() => set({ rating: String(n) })} />{t("ratingUp", { n })}</label>), "rating")}
    {active > 0 && <button className="link mt-4" onClick={clear}>{t("clearAll")}</button>}
  </>;
  return (
    <>
      {r.category && <Crumbs items={r.category.breadcrumbs} />}
      <div className="wrap pt-6">
        <h1 className="text-[2.2rem]">{q ? t("resultsFor", { q }) : r.category?.name ?? t("shopAll")}</h1>
        {r.category?.description && <p className="mt-1.5 max-w-2xl text-soft">{r.category.description}</p>}
        <div className="mt-5 flex items-center justify-between gap-3 border-y py-2.5">
          <p aria-live="polite">{t("items", { n: r.meta.total })}</p>
          <div className="flex items-center gap-2"><button className="btn btn-line btn-sm lg:hidden" onClick={() => setOpen(true)}><SlidersHorizontal size={16} />{t("filters")}{active > 0 && ` (${active})`}</button>
            <select aria-label={t("sortBy")} className="field !min-h-9 !w-auto !py-1" value={sp.get("sort") ?? (q ? "relevance" : "popular")} onChange={(e) => set({ sort: e.target.value })}>{q && <option value="relevance">{t("relevance")}</option>}<option value="popular">{t("popular")}</option><option value="price_asc">{t("priceLow")}</option><option value="price_desc">{t("priceHigh")}</option><option value="newest">{t("newest")}</option></select></div>
        </div>
      </div>
      <div className="wrap grid gap-10 pt-6 lg:grid-cols-[230px_1fr]">
        <aside className="hidden lg:block" aria-label={t("filters")}>{filters}</aside>
        <div className={busy ? "opacity-50 transition-opacity" : ""}>
          {r.fuzzy && r.data.length > 0 && <div className="mb-5"><Alert tone="note">{t("fuzzy")}</Alert></div>}
          {r.data.length ? <Grid items={r.data} cols={3} /> : <Empty title={t("noResults")} body={t("noResultsBody")}>{active > 0 && <button className="btn btn-main" onClick={clear}>{t("clearAll")}</button>}<Link href="/quote" className="btn btn-line">{t("getQuote")}</Link></Empty>}
          {r.meta.pages > 1 && <nav className="mt-12 flex items-center justify-between border-t pt-4"><button className="btn btn-line" disabled={r.meta.page <= 1} onClick={() => set({ page: String(r.meta.page - 1) })}>{t("prev")}</button><span>{t("pageOf", { a: r.meta.page, b: r.meta.pages })}</span><button className="btn btn-line" disabled={r.meta.page >= r.meta.pages} onClick={() => set({ page: String(r.meta.page + 1) })}>{t("next")}</button></nav>}
        </div>
      </div>
      {open && <div className="fixed inset-0 z-50 flex flex-col bg-paper lg:hidden" role="dialog" aria-modal="true" aria-label={t("filters")}><div className="flex items-center justify-between border-b px-4 py-2"><h2 className="text-xl">{t("filters")}</h2><button autoFocus className="flex h-11 w-11 items-center justify-center" aria-label={t("close")} onClick={() => setOpen(false)}><X /></button></div><div className="flex-1 overflow-auto px-4 pb-6">{filters}</div><div className="border-t p-3"><button className="btn btn-main w-full" onClick={() => setOpen(false)}>{t("showResults", { n: r.meta.total })}</button></div></div>}
    </>
  );
}
