import type { MetadataRoute } from "next";
export const dynamic = "force-dynamic";
const SITE = process.env.SITE_URL ?? "http://localhost:3000";
export default async function sitemap(): Promise<MetadataRoute.Sitemap> {
  const d = await fetch(`${process.env.API_URL ?? "http://127.0.0.1:8000"}/api/v1/sitemap`, { headers: { Accept: "application/json", "X-Server-Render": "1" }, next: { revalidate: 3600 } }).then((r) => r.json());
  const e = (p: string, lastModified?: string) => ({ url: `${SITE}${p}`, lastModified, alternates: { languages: { "en-IN": `${SITE}${p}`, "hi-IN": `${SITE}/hi${p}`, "pa-IN": `${SITE}/pa${p}` } } });
  return [e(""), e("/shop"), e("/wholesale"), e("/quote"), e("/contact"), ...d.categories.map((s: string) => e(`/c/${s}`)), ...d.products.map((p: { slug: string; updated_at: string }) => e(`/p/${p.slug}`, p.updated_at))];
}
