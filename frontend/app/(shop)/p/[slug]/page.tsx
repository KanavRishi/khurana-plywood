import type { Metadata } from "next";
import { ProductView } from "@/components/product";
import { alternates, serverT, sget, SITE } from "@/lib/server";
import type { Card, Product, Review } from "@/lib/types";
type P = { params: Promise<{ slug: string }>; searchParams: Promise<{ v?: string }> };
type Data = { product: Product; bought_together: Card[]; complementary: Card[]; similar: Card[]; reviews: Review[] };
const load = async (p: P) => sget<Data>(`/products/${encodeURIComponent((await p.params).slug)}`);
export async function generateMetadata(p: P): Promise<Metadata> {
  const { product: x } = await load(p);
  const title = x.meta_title ?? x.name, description = x.meta_description ?? x.summary ?? undefined;
  return { title, description, alternates: await alternates(`/p/${x.slug}`), openGraph: { title, description, images: x.images[0] ? [x.images[0].url] : undefined } };
}
export default async function ProductPage(p: P) {
  const d = await load(p);
  await serverT();
  const x = d.product;
  const ld = { "@context": "https://schema.org", "@type": "Product", name: x.name, description: x.summary, brand: x.brand ? { "@type": "Brand", name: x.brand.name } : undefined, image: x.images.map((i) => i.url), url: `${SITE}/p/${x.slug}`,
    aggregateRating: x.rating_count ? { "@type": "AggregateRating", ratingValue: x.rating, reviewCount: x.rating_count } : undefined,
    offers: x.variants.map((v) => ({ "@type": "Offer", sku: v.sku, name: v.label, price: v.pricing.price, priceCurrency: "INR", availability: `https://schema.org/${v.stock === "out" ? "OutOfStock" : "InStock"}` })) };
  const crumbs = { "@context": "https://schema.org", "@type": "BreadcrumbList", itemListElement: x.breadcrumbs.map((c, i) => ({ "@type": "ListItem", position: i + 1, name: c.name, item: `${SITE}/c/${c.slug}` })) };
  return <><script type="application/ld+json" dangerouslySetInnerHTML={{ __html: JSON.stringify([ld, crumbs]).replace(/</g, "\\u003c") }} /><ProductView {...d} initial={Number((await p.searchParams).v) || undefined} /></>;
}
