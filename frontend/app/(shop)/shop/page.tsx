import type { Metadata } from "next";
import { Listing, type Results } from "@/components/listing";
import { listQuery } from "@/lib/query";
import { alternates, bootstrap, serverT, sget } from "@/lib/server";
type P = { searchParams: Promise<Record<string, string | string[] | undefined>> };
export async function generateMetadata({ searchParams }: P): Promise<Metadata> { const t = await serverT(); const q = (await searchParams).q; return { title: q ? t("resultsFor", { q: String(q) }) : t("shopAll"), alternates: await alternates("/shop"), robots: q ? { index: false } : undefined }; }
export default async function Shop({ searchParams }: P) {
  const sp = await searchParams;
  const [r, boot] = await Promise.all([sget<Results>(`/products?${listQuery(sp)}`), bootstrap()]);
  return <Listing r={r} q={sp.q ? String(sp.q) : undefined}>{boot.categories}</Listing>;
}
