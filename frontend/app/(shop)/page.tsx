import type { Metadata } from "next";
import { Link } from "@/components/ctx";
import { MaterialArt } from "@/components/art";
import { Row, Stars } from "@/components/bits";
import { Hero } from "@/components/hero";
import { StoreCard } from "@/components/store";
import { alternates, bootstrap, serverT, sget } from "@/lib/server";
import type { Card, Product, Review } from "@/lib/types";

export async function generateMetadata(): Promise<Metadata> { return { alternates: await alternates("/") }; }

type Home = { banners: { title: string; subtitle: string | null; cta: string | null; link: string | null }[]; brands: { name: string; slug: string; description: string | null }[]; reviews: Review[] } & Record<"best_sellers" | "featured" | "new_arrivals" | "offers" | "plywood" | "laminates" | "hardware", Card[]>;

export default async function HomePage() {
  const [h, boot, t] = await Promise.all([sget<Home>("/home"), bootstrap(), serverT()]);
  const lead = [...h.plywood, ...h.featured].filter((p) => p.art.material === "ply").sort((a, b) => b.thicknesses.length - a.thicknesses.length)[0];
  const hero = lead ? (await sget<{ product: Product }>(`/products/${lead.slug}`)).product : null;
  return (
    <>
      <Hero product={hero} />
      {h.banners.map((b) => <div key={b.title} className="border-b bg-white"><div className="wrap flex flex-wrap items-center justify-between gap-3 py-4"><p><strong className="font-semibold">{b.title}</strong>{b.subtitle && <> {b.subtitle}</>}</p>{b.link && b.cta && <Link href={b.link} className="link">{b.cta}</Link>}</div></div>)}
      <section className="wrap mt-14">
        <h2 className="mb-5 text-[1.7rem]">{t("shopByCategory")}</h2>
        <ul className="grid grid-cols-2 gap-px border bg-line md:grid-cols-3">
          {boot.categories.map((c) => <li key={c.id} className="relative bg-white p-3 md:p-5"><MaterialArt art={{ material: c.material, seed: c.id + 3, swatch: c.material === "laminate" ? "#1f5a72" : c.material === "ply" ? "#b98456" : null, finish: "gloss", shape: c.children[0]?.slug }} className="aspect-[5/3] w-full" /><h3 className="mt-3 text-xl"><Link href={`/c/${c.slug}`} className="after:absolute after:inset-0 hover:underline">{c.name}</Link></h3><p className="hidden text-soft sm:block">{c.description}</p></li>)}
        </ul>
      </section>
      <Row title={h.best_sellers.length ? t("bestSellers") : t("featured")} items={h.best_sellers.length ? h.best_sellers : h.featured} href="/shop" />
      <Row title={t("offers")} items={h.offers} />
      <Row title={t("plyCollections")} items={h.plywood} href="/c/plywood" />
      {h.laminates.length > 0 && <section className="mt-16 bg-white py-12"><div className="wrap"><div className="mb-5 flex items-baseline justify-between gap-4"><h2 className="text-[1.7rem]">{t("laminateWall")}</h2><Link href="/c/laminates" className="link shrink-0">{t("viewAll")}</Link></div>
        <ul className="grid grid-cols-3 gap-3 md:grid-cols-6 md:gap-5">{h.laminates.map((p) => <li key={p.id} className="relative"><MaterialArt art={p.art} className="aspect-[4/5] w-full" /><Link href={`/p/${p.slug}`} className="mt-2 block text-[.95rem] leading-snug after:absolute after:inset-0 hover:underline">{p.name}</Link></li>)}</ul></div></section>}
      <section className="wrap mt-16"><div className="grid gap-px border bg-line md:grid-cols-2">
        <div className="bg-white p-6 md:p-9"><h2 className="text-2xl">{t("retailTitle")}</h2><p className="mt-2 max-w-md">{t("retailBody")}</p><Link href="/shop" className="btn btn-line mt-5">{t("shopAll")}</Link></div>
        <div className="bg-forest p-6 text-paper md:p-9"><h2 className="text-2xl">{t("tradeTitle")}</h2><p className="mt-2 max-w-md">{t("tradeBody")}</p><Link href="/wholesale" className="btn mt-5 bg-gold text-ink hover:bg-paper">{t("openTrade")}</Link></div>
      </div></section>
      <Row title={t("hardwareRow")} items={h.hardware} href="/c/hardware" />
      <Row title={t("newArrivals")} items={h.new_arrivals} href="/shop?sort=newest" />
      {h.brands.length > 0 && <section className="wrap mt-16"><h2 className="mb-5 text-[1.7rem]">{t("brands")}</h2><ul className="grid border-l border-t bg-white sm:grid-cols-2 lg:grid-cols-3">{h.brands.map((b) => <li key={b.slug} className="relative border-b border-r p-5"><Link href={`/shop?brand=${b.slug}`} className="text-xl font-semibold text-forest after:absolute after:inset-0 hover:underline" style={{ fontStretch: "85%" }}>{b.name}</Link><p className="text-soft">{b.description}</p></li>)}</ul></section>}
      <section className="wrap mt-16 grid gap-10 lg:grid-cols-[1fr_1fr]">
        <div><h2 className="text-[1.7rem]">{t("whyTitle")}</h2><dl className="mt-4 divide-y border-y">{([["why1", "why1b"], ["why2", "why2b"], ["why3", "why3b"]] as const).map(([a, b]) => <div key={a} className="grid gap-1 py-4 sm:grid-cols-[9rem_1fr]"><dt className="font-semibold">{t(a)}</dt><dd>{t(b)}</dd></div>)}</dl></div>
        <StoreCard />
      </section>
      {h.reviews.length > 0 && <section className="wrap mt-16"><h2 className="mb-5 text-[1.7rem]">{t("customerSay")}</h2><ul className="grid gap-6 md:grid-cols-3">{h.reviews.map((r, i) => <li key={i} className="border-t-2 border-gold pt-4"><Stars value={r.rating} /><blockquote className="mt-2">{r.body}</blockquote><p className="mt-2 text-soft">{r.name}, {r.product}</p></li>)}</ul></section>}
    </>
  );
}
