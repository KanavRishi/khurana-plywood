/** Only known filters go to the API, so a made-up address cannot cause an error page. */
export function listQuery(sp: Record<string, string | string[] | undefined>, extra: Record<string, string> = {}) {
  const p = new URLSearchParams(extra);
  for (const [k, v] of Object.entries(sp)) {
    const x = Array.isArray(v) ? v[0] : v;
    if (!x) continue;
    if (/^attr\[[a-z0-9_]+\]$/.test(k) || (k === "q" && x.length <= 100) || (k === "brand" && x.length <= 500)) p.set(k, x);
    else if ((k === "min" || k === "max") && /^\d{1,9}(\.\d{1,2})?$/.test(x)) p.set(k, x);
    else if (k === "in_stock" && x === "1") p.set(k, x);
    else if (k === "rating" && /^[1-5]$/.test(x)) p.set(k, x);
    else if (k === "page" && /^[1-9]\d{0,4}$/.test(x)) p.set(k, x);
    else if (k === "sort" && ["relevance", "popular", "price_asc", "price_desc", "newest"].includes(x)) p.set(k, x);
  }
  return p.toString();
}
