import type { Metadata } from "next";
import { Listing, type Results } from "@/components/listing";
import { listQuery } from "@/lib/query";
import { alternates, bootstrap, sget } from "@/lib/server";
import type { Category } from "@/lib/types";
type P = { params: Promise<{ slug: string }>; searchParams: Promise<Record<string, string | string[] | undefined>> };
const load = async ({ params, searchParams }: P) => sget<Results>(`/products?${listQuery(await searchParams, { category: (await params).slug })}`);
export async function generateMetadata(p: P): Promise<Metadata> { const { category: c } = await load(p); return { title: c?.name, description: c?.description ?? undefined, alternates: await alternates(`/c/${(await p.params).slug}`) }; }
export default async function CategoryPage(p: P) {
  const [r, boot, { slug }] = await Promise.all([load(p), bootstrap(), p.params]);
  const find = (cs: Category[]): Category | undefined => cs.reduce<Category | undefined>((f, c) => f ?? (c.slug === slug ? c : find(c.children)), undefined);
  return <Listing r={r}>{find(boot.categories)?.children ?? []}</Listing>;
}
