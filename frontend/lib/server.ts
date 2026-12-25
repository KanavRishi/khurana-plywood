import "server-only";
import { headers } from "next/headers";
import { notFound } from "next/navigation";
import { cache } from "react";
import { translator, type Locale } from "./i18n";
import type { Bootstrap } from "./types";

export const SITE = process.env.SITE_URL ?? "http://localhost:3000";
const API = process.env.API_URL ?? "http://127.0.0.1:8000";

export async function locale(): Promise<Locale> { return ((await headers()).get("x-locale") as Locale) || "en"; }
export async function serverT() { return translator(await locale()); }

/** Page data for the first render. The visitor's cookie goes along, so an approved business sees its own prices and nobody else's are ever cached. */
export const sget = cache(async <T,>(path: string): Promise<T> => {
  const h = await headers();
  const r = await fetch(`${API}/api/v1${path}`, {
    cache: "no-store",
    headers: { Accept: "application/json", "X-Locale": await locale(), "X-Server-Render": "1", Cookie: h.get("cookie") ?? "", "X-Forwarded-For": h.get("x-forwarded-for") ?? "" },
  });
  if (r.status === 404 || r.status === 422) notFound();
  if (!r.ok) throw new Error(`API ${r.status} for ${path}`);
  return r.json();
}) as <T>(path: string) => Promise<T>;

export const bootstrap = () => sget<Bootstrap>("/bootstrap");

/** Canonical address plus the same page in the other languages. */
export async function alternates(path: string) {
  const l = await locale();
  const p = path === "/" ? "" : path;
  return { canonical: `${SITE}${l === "en" ? "" : `/${l}`}${p}` || SITE, languages: { "en-IN": `${SITE}${p}`, "hi-IN": `${SITE}/hi${p}`, "pa-IN": `${SITE}/pa${p}`, "x-default": `${SITE}${p}` } };
}
