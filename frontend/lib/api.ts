"use client";
import { errorText, type Locale } from "./i18n";

export class ApiError extends Error {
  constructor(public status: number, public code: string | undefined, message: string, public fields: Record<string, string>, public data: any) { super(message); }
}
const cookie = (n: string) => typeof document === "undefined" ? "" : decodeURIComponent(document.cookie.split("; ").find((c) => c.startsWith(n + "="))?.slice(n.length + 1) ?? "");
const currentLocale = (): Locale => (document.documentElement.lang as Locale) || "en";

/** Browser calls to the shop API, on the same address as the site, so the session cookie stays HttpOnly. */
export async function api<T = any>(path: string, opts: { method?: string; body?: unknown; form?: FormData } = {}): Promise<T> {
  const locale = currentLocale();
  const method = opts.method ?? (opts.body || opts.form ? "POST" : "GET");
  if (method !== "GET" && !cookie("XSRF-TOKEN")) await fetch("/api/v1/me", { headers: { Accept: "application/json" } });
  const send = () => fetch(`/api/v1${path}`, {
    method, credentials: "same-origin",
    headers: { Accept: "application/json", "X-Locale": locale, "X-XSRF-TOKEN": cookie("XSRF-TOKEN"), ...(opts.body ? { "Content-Type": "application/json" } : {}) },
    body: opts.form ?? (opts.body ? JSON.stringify(opts.body) : undefined),
  });
  let r: Response;
  try {
    r = await send();
    if (r.status === 419) { await fetch("/api/v1/me"); r = await send(); } // the session had expired; take a fresh token once
  } catch { throw new ApiError(0, "offline", OFFLINE[locale], {}, null); }
  const data = await r.json().catch(() => null);
  if (r.ok) return data as T;
  const fields: Record<string, string> = {};
  for (const [k, v] of Object.entries(data?.errors ?? {})) fields[k] = locale === "en" ? (v as string[])[0] : CHECK[locale];
  const code = r.status === 429 ? "throttle" : data?.code;
  const msg = r.status === 429 && locale === "en" ? "Too many tries. Please wait a minute and try again." : r.status >= 500 && !data?.code ? OFFLINE[locale] : errorText(locale, code, data?.message ?? "Something went wrong. Please try again.");
  throw new ApiError(r.status, code, msg, fields, data);
}
const OFFLINE = { en: "We could not reach the store. Check your connection and try again.", hi: "दुकान से संपर्क नहीं हुआ। अपना इंटरनेट देखकर फिर कोशिश करें।", pa: "ਦੁਕਾਨ ਨਾਲ ਸੰਪਰਕ ਨਹੀਂ ਹੋਇਆ। ਆਪਣਾ ਇੰਟਰਨੈੱਟ ਵੇਖ ਕੇ ਫਿਰ ਕੋਸ਼ਿਸ਼ ਕਰੋ।" };
const CHECK = { en: "", hi: "कृपया इसे जाँचें", pa: "ਕਿਰਪਾ ਕਰਕੇ ਇਸਨੂੰ ਜਾਂਚੋ" };
