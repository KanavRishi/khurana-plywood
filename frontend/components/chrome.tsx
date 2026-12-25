"use client";
import { ChevronDown, Heart, Menu, Search, ShoppingCart, User as UserIcon, X } from "lucide-react";
import { usePathname, useRouter, useSearchParams } from "next/navigation";
import { Suspense, useEffect, useRef, useState } from "react";
import { api } from "@/lib/api";
import { rupees } from "@/lib/format";
import { LOCALES } from "@/lib/i18n";
import { Mark, MaterialArt } from "./art";
import { Link, useShop } from "./ctx";

export function Logo({ light }: { light?: boolean }) {
  const { locale } = useShop();
  const name = { en: "Khurana Plywood", hi: "खुराना प्लाईवुड", pa: "ਖੁਰਾਣਾ ਪਲਾਈਵੁੱਡ" }[locale];
  return <Link href="/" className="flex shrink-0 items-center gap-2.5"><Mark className="h-9 w-9" light={light} /><span className={`text-[1.3rem] font-semibold leading-none ${light ? "text-paper" : "text-forest"}`} style={{ fontStretch: "84%" }}>{name}</span></Link>;
}

/** Same page, other language. A full page load, so the document language and fonts change with it. */
function LanguageLinks({ compact }: { compact?: boolean }) {
  const { locale, t } = useShop();
  const path = usePathname().replace(/^\/(hi|pa)(?=\/|$)/, "") || "/";
  const qs = useSearchParams().toString();
  return (
    <nav aria-label={t("language")} className="flex items-center gap-1">
      {LOCALES.map((l) => <a key={l.code} hrefLang={l.code} lang={l.code} aria-current={l.code === locale ? "true" : undefined} href={(l.code === "en" ? path : `/${l.code}${path === "/" ? "" : path}`) + (qs ? `?${qs}` : "")}
        className={`rounded-sm px-2 py-1 ${l.code === locale ? "bg-gold text-ink" : "hover:underline"} ${compact ? "min-h-11 flex items-center px-4 border" : ""}`}>{l.name}</a>)}
    </nav>
  );
}
const Languages = (p: { compact?: boolean }) => <Suspense><LanguageLinks {...p} /></Suspense>;

type Suggest = { popular: string[]; categories: { name: string; slug: string }[]; products: any[] };
function SearchBox() {
  const { t, href } = useShop();
  const router = useRouter();
  const [q, setQ] = useState("");
  const [open, setOpen] = useState(false);
  const [data, setData] = useState<Suggest | null>(null);
  const [recent, setRecent] = useState<string[]>([]);
  const [sel, setSel] = useState(-1);
  const box = useRef<HTMLDivElement>(null);
  useEffect(() => { try { setRecent(JSON.parse(localStorage.getItem("kp_recent") ?? "[]")); } catch {} }, [open]);
  useEffect(() => {
    if (!open) return;
    const id = setTimeout(() => api<Suggest>(`/search/suggest?q=${encodeURIComponent(q.trim())}`).then((d) => { setData(d); setSel(-1); }).catch(() => {}), q ? 180 : 0);
    return () => clearTimeout(id);
  }, [q, open]);
  useEffect(() => { const f = (e: PointerEvent) => !box.current?.contains(e.target as Node) && setOpen(false); addEventListener("pointerdown", f); return () => removeEventListener("pointerdown", f); }, []);
  const go = (term: string) => {
    const v = term.trim();
    if (!v) return;
    try { localStorage.setItem("kp_recent", JSON.stringify([v, ...recent.filter((x) => x !== v)].slice(0, 5))); } catch {}
    setQ(v); setOpen(false); router.push(href(`/shop?q=${encodeURIComponent(v)}`));
  };
  const words = q ? [] : [...recent.map((w) => ["r", w]), ...(data?.popular ?? []).filter((w) => !recent.includes(w)).map((w) => ["p", w])];
  const opts: { href?: string; run: () => void }[] = q
    ? [...(data?.categories ?? []).map((c) => ({ run: () => { setOpen(false); router.push(href(`/c/${c.slug}`)); } })), ...(data?.products ?? []).map((p) => ({ run: () => { setOpen(false); router.push(href(`/p/${p.slug}`)); } }))]
    : words.map(([, w]) => ({ run: () => go(w) }));
  const key = (e: React.KeyboardEvent) => {
    if (e.key === "Escape") setOpen(false);
    if (e.key === "ArrowDown" || e.key === "ArrowUp") { e.preventDefault(); setSel((s) => Math.max(-1, Math.min(opts.length - 1, s + (e.key === "ArrowDown" ? 1 : -1)))); }
  };
  const row = (i: number) => `flex w-full items-center gap-3 px-4 py-2 text-left ${sel === i ? "bg-sand" : "hover:bg-sand"}`;
  let n = -1;
  return (
    <div ref={box} className="relative w-full">
      <form role="search" onSubmit={(e) => { e.preventDefault(); sel >= 0 && opts[sel] ? opts[sel].run() : go(q); }} className="flex">
        <input className="field !rounded-r-none !border-r-0" type="search" value={q} onChange={(e) => setQ(e.target.value)} onFocus={() => setOpen(true)} onKeyDown={key} placeholder={t("searchHint")} aria-label={t("search")} role="combobox" aria-expanded={open} aria-controls="suggest" autoComplete="off" maxLength={100} />
        <button className="btn btn-main !rounded-l-none !px-4" aria-label={t("search")}><Search size={20} /></button>
      </form>
      {open && data && (
        <div id="suggest" className="panel absolute inset-x-0 top-full z-40 mt-1 max-h-[70vh] overflow-auto py-2">
          {!q && [["r", t("recentSearches")], ["p", t("popularSearches")]].map(([k, title]) => words.some((w) => w[0] === k) && <div key={k}><p className="px-4 py-1 text-sm text-soft">{title}</p>{words.filter((w) => w[0] === k).map(([, w]) => { n++; const i = n; return <button key={w} type="button" className={row(i)} onClick={() => go(w)}>{w}</button>; })}</div>)}
          {q && data.categories.map((c) => { n++; return <Link key={c.slug} href={`/c/${c.slug}`} className={row(n)} onClick={() => setOpen(false)}><span className="font-medium">{c.name}</span></Link>; })}
          {q && data.products.map((p) => { n++; return <Link key={p.slug} href={`/p/${p.slug}`} className={row(n)} onClick={() => setOpen(false)}>{p.image ? <img src={p.image} alt="" className="h-11 w-14 object-cover" /> : <MaterialArt art={p.art} className="h-11 w-14 shrink-0" />}<span className="min-w-0 flex-1 truncate">{p.name}</span><span className="text-soft">{rupees(p.price?.price)}</span></Link>; })}
          {q && !data.categories.length && !data.products.length && <p className="px-4 py-3 text-soft">{t("noSuggest")}</p>}
        </div>
      )}
    </div>
  );
}

export function Header() {
  const { boot, t, cart, user, ready, wish, locale } = useShop();
  const [menu, setMenu] = useState(false);
  const [openCat, setOpenCat] = useState<string | null>(null);
  const path = usePathname();
  useEffect(() => { setMenu(false); setOpenCat(null); }, [path]);
  useEffect(() => { const f = (e: KeyboardEvent) => e.key === "Escape" && (setMenu(false), setOpenCat(null)); addEventListener("keydown", f); return () => removeEventListener("keydown", f); }, []);
  const s = boot.settings;
  const note = locale === "en" ? s.announcement : s[`announcement_${locale}`] || s.announcement;
  const icon = "relative flex h-11 min-w-11 items-center justify-center gap-2 px-1.5 hover:text-walnut";
  const badge = (n: number) => n > 0 && <span className="absolute right-0 top-0.5 min-w-5 rounded-full bg-gold px-1 text-center text-xs font-semibold leading-5 text-ink">{n}</span>;
  return (
    <header className="bg-paper">
      <div className="bg-forest text-[.92rem] text-paper">
        <div className="wrap flex min-h-9 items-center justify-between gap-4 py-1"><p className="min-w-0">{note ?? s.address}</p><div className="hidden shrink-0 md:block"><Languages /></div></div>
      </div>
      <div className="wrap flex flex-wrap items-center gap-x-4 gap-y-2 py-3 lg:flex-nowrap lg:gap-8">
        <button className={`${icon} -ml-2 lg:hidden`} onClick={() => setMenu(true)} aria-label={t("menu")}><Menu /></button>
        <Logo />
        <div className="order-last w-full lg:order-none lg:flex-1"><SearchBox /></div>
        <div className="ml-auto flex items-center gap-1 md:gap-3">
          <Link href={user ? "/account" : "/login"} className={icon}><UserIcon size={22} /><span className="hidden xl:inline">{ready && user ? user.name.split(" ")[0] : t("signIn")}</span><span className="sr-only xl:hidden">{t("account")}</span></Link>
          <Link href="/wishlist" className={`${icon} hidden sm:flex`} aria-label={t("wishlist")}><Heart size={22} />{badge(wish.length)}</Link>
          <Link href="/cart" className={icon} aria-label={`${t("cart")}, ${cart?.count ?? 0}`}><ShoppingCart size={22} />{badge(cart?.count ?? 0)}</Link>
        </div>
      </div>
      <nav aria-label={t("shopLinks")} className="hidden border-y bg-white lg:block" onMouseLeave={() => setOpenCat(null)}>
        <div className="wrap relative flex items-stretch">
          {boot.categories.map((c) => (
            <div key={c.id} onMouseEnter={() => setOpenCat(c.slug)}>
              <div className="flex items-center"><Link href={`/c/${c.slug}`} className="py-3 pr-1 hover:text-walnut">{c.name}</Link>
                {c.children.length > 0 && <button className="mr-4 flex h-8 w-6 items-center justify-center" aria-expanded={openCat === c.slug} aria-label={`${t("menu")}: ${c.name}`} onClick={() => setOpenCat(openCat === c.slug ? null : c.slug)}><ChevronDown size={15} /></button>}</div>
              {openCat === c.slug && c.children.length > 0 && <div className="panel absolute left-8 right-8 top-full z-30 grid grid-cols-[260px_1fr] gap-8 border-t-0 p-6">
                <div><MaterialArt art={{ material: c.material, seed: c.id, swatch: c.material === "laminate" ? "#1f5a72" : null, finish: "gloss", shape: c.children[0]?.slug }} className="aspect-[5/3] w-full" /><p className="mt-3 text-soft">{c.description}</p></div>
                <ul className="grid content-start gap-x-6 sm:grid-cols-2 xl:grid-cols-3">{c.children.map((k) => <li key={k.id}><Link href={`/c/${k.slug}`} className="block py-2 hover:text-walnut hover:underline">{k.name}</Link></li>)}</ul>
              </div>}
            </div>
          ))}
          <Link href="/wholesale" className="ml-auto py-3 font-semibold text-walnut hover:underline">{t("wholesale")}</Link>
        </div>
      </nav>
      {menu && <div className="fixed inset-0 z-50 lg:hidden" role="dialog" aria-modal="true" aria-label={t("menu")}>
        <button className="absolute inset-0 bg-ink/50" aria-label={t("close")} onClick={() => setMenu(false)} />
        <div className="absolute inset-y-0 left-0 w-[86%] max-w-sm overflow-auto bg-paper p-4">
          <div className="flex items-center justify-between"><Logo /><button autoFocus className="flex h-11 w-11 items-center justify-center" onClick={() => setMenu(false)} aria-label={t("close")}><X /></button></div>
          <div className="my-4"><Languages compact /></div>
          <ul className="divide-y border-y">{boot.categories.map((c) => <li key={c.id}><details><summary className="flex min-h-12 items-center justify-between text-lg">{c.name}<ChevronDown size={18} /></summary><ul className="pb-3 pl-3"><li><Link className="block py-2 font-medium" href={`/c/${c.slug}`}>{t("viewAll")}</Link></li>{c.children.map((k) => <li key={k.id}><Link className="block py-2" href={`/c/${k.slug}`}>{k.name}</Link></li>)}</ul></details></li>)}</ul>
          <ul className="mt-2">{([["/wishlist", "wishlist"], ["/wholesale", "wholesale"], ["/quote", "getQuote"], ["/bulk-order", "bulkOrder"], ["/track", "trackOrder"], ["/contact", "contact"]] as const).map(([h, k]) => <li key={h}><Link className="block py-2.5" href={h}>{t(k)}</Link></li>)}</ul>
        </div>
      </div>}
    </header>
  );
}

export function whatsappUrl(number: string, text: string) { const d = number.replace(/\D/g, ""); return `https://wa.me/${d.length === 10 ? "91" + d : d}?text=${encodeURIComponent(text)}`; }

export function Footer() {
  const { boot, t, user } = useShop();
  const s = boot.settings;
  const col = (title: string, links: [string, string][]) => <div><h2 className="mb-3 text-lg text-gold">{title}</h2><ul>{links.map(([h, x]) => <li key={h}><Link href={h} className="inline-block py-1.5 hover:underline">{x}</Link></li>)}</ul></div>;
  return (
    <footer className="mt-20 bg-forest-deep text-paper">
      <div className="wrap grid gap-10 py-12 md:grid-cols-2 lg:grid-cols-[1.5fr_1fr_1fr_1fr]">
        <div><Logo light /><p className="mt-4 max-w-xs">{t("footerAbout")}</p><address className="mt-4 not-italic">{s.address}{s.city && <>, {s.city}</>}{s.pincode && <> {s.pincode}</>}{s.phone && <><br /><a className="underline underline-offset-4" href={`tel:${s.phone}`}>{s.phone}</a></>}{s.gstin && <><br />GSTIN {s.gstin}</>}</address></div>
        {col(t("shopLinks"), boot.categories.map((c) => [`/c/${c.slug}`, c.name]))}
        {col(t("tradeLinks"), [["/wholesale", t("openTrade")], ["/bulk-order", t("bulkOrder")], ["/quote", t("getQuote")]])}
        {col(t("helpLinks"), [["/track", t("trackOrder")], ["/account", t("account")], ["/contact", t("contact")], ...(user?.is_staff ? [["/admin", t("admin")] as [string, string]] : [])])}
      </div>
      <div className="border-t border-white/20"><div className="wrap flex flex-wrap items-center justify-between gap-3 py-4"><p>© {new Date().getFullYear()} {s.legal_name ?? s.store_name}</p><Languages /></div></div>
    </footer>
  );
}
