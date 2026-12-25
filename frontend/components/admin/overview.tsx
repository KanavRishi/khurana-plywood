"use client";
import Link from "next/link";
import { useRouter, useSearchParams } from "next/navigation";
import { useState } from "react";
import { rupees } from "@/lib/format";
import { Bars, C1, C2, Columns } from "./chart";
import { Head, useGet, useAdmin, Wait, words, type Col } from "./kit";

const iso = (d: Date) => new Intl.DateTimeFormat("en-CA", { timeZone: "Asia/Kolkata" }).format(d);
const back = (n: number) => iso(new Date(Date.now() - n * 864e5));
function useRange() {
  const sp = useSearchParams(), r = useRouter();
  const from = sp.get("from") ?? back(29), to = sp.get("to") ?? back(0);
  return { from, to, set: (f: string, t: string) => { const p = new URLSearchParams(sp.toString()); p.set("from", f); p.set("to", t); r.replace(`?${p}`, { scroll: false }); } };
}
function Range({ r }: { r: ReturnType<typeof useRange> }) {
  const presets: [string, string, string][] = [["Today", back(0), back(0)], ["7 days", back(6), back(0)], ["30 days", back(29), back(0)], ["90 days", back(89), back(0)], ["12 months", back(364), back(0)]];
  return <div className="flex flex-wrap items-center gap-1.5">{presets.map(([l, f, t]) => <button key={l} aria-pressed={r.from === f && r.to === t} className={`btn btn-sm ${r.from === f && r.to === t ? "btn-main" : "btn-line"}`} onClick={() => r.set(f, t)}>{l}</button>)}<input type="date" aria-label="From" className="field !min-h-[34px] !w-auto !py-0" value={r.from} max={r.to} onChange={(e) => e.target.value && r.set(e.target.value, r.to)} /><input type="date" aria-label="To" className="field !min-h-[34px] !w-auto !py-0" value={r.to} min={r.from} onChange={(e) => e.target.value && r.set(r.from, e.target.value)} /></div>;
}
const METHOD: Record<string, string> = { razorpay: "Online", cod: "Cash on delivery", credit: "Credit", bank_transfer: "Bank transfer" };
const SETTING: Record<string, string> = { legal_name: "legal name", state: "state", gstin: "GSTIN", phone: "phone", pincode: "pincode" };

export function DashboardScreen() {
  const r = useRange(), { can } = useAdmin();
  const g = useGet(`/dashboard?from=${r.from}&to=${r.to}`);
  const d = g.data, k = d?.kpis;
  if (!d) return <><Head title="Dashboard" /><Wait err={g.err} retry={g.load} /></>;
  const change = (a: any, b: any) => Number(b) > 0 ? `${Number(a) >= Number(b) ? "+" : "−"}${Math.abs(Math.round((100 * (Number(a) - Number(b))) / Number(b)))}% on the period before` : "No sales in the period before";
  const label = (x: any) => { const [y, m, dd] = x.day.split("-"); const mon = new Date(Date.UTC(+y, +m - 1, 1)).toLocaleString("en-IN", { month: "short", timeZone: "UTC" }); return d.step === "month" ? `${mon} ${y.slice(2)}` : `${+dd} ${mon}`; };
  const todo = [["orders", "/admin/orders?attention=1", "orders need a decision", "orders.view"], ["businesses", "/admin/customers?segment=pending", "wholesale applications", "business.approve"], ["quotes", "/admin/quotations?status=requested", "quotation requests", "quotations.manage"], ["returns", "/admin/returns", "returns in progress", "orders.view"], ["reviews", "/admin/reviews?status=pending", "reviews to check", "content.manage"], ["support", "/admin/support?status=open", "open messages", "customers.manage"]].filter(([x, , , p]) => d.attention[x] > 0 && can(p));
  const small: [string, any, string?][] = [["Today", rupees(k.today)], ["This month", rupees(Math.round(k.month))], ["Orders to process", k.pending, "/admin/orders"], ["Delivered", k.completed], ["Cancelled", k.cancelled], ["Customers", k.customers, "/admin/customers"], ["Wholesale customers", k.wholesale_customers, "/admin/customers?segment=wholesale"], ["Low stock", k.low_stock, "/admin/stock?filter=low"], ["Out of stock", k.out_of_stock, "/admin/stock?filter=out"], ...(k.stock_value ? [["Stock at cost", rupees(Math.round(k.stock_value))] as [string, any]] : [])];
  return <div className={g.busy ? "opacity-60" : ""}>
    <Head title="Dashboard"><Range r={r} /></Head>
    {d.missing_settings.length > 0 && can("settings.manage") && <p className="mb-5 border-l-4 border-gold bg-white px-4 py-3">Tax invoices are off until you add your {d.missing_settings.map((x: string) => SETTING[x]).join(", ")}. <Link href="/admin/settings" className="link">Open shop settings</Link></p>}
    {todo.length > 0 && <ul className="mb-5 flex flex-wrap gap-x-6 gap-y-2 border-y py-3">{todo.map(([x, h, l]) => <li key={x}><Link href={h} className="link"><strong>{d.attention[x]}</strong> {l}</Link></li>)}</ul>}
    <div className="grid gap-px border bg-line md:grid-cols-2 xl:grid-cols-4">{[["Sales with GST", rupees(Math.round(k.revenue)), change(k.revenue, k.revenue_previous)], ["Orders", k.orders, change(k.orders, k.orders_previous)], ["Average order", rupees(Math.round(k.average_order)), ""], ...(k.gross_profit ? [["Gross profit estimate", rupees(Math.round(k.gross_profit)), "Before GST, after cost of goods"]] : [])].map(([a, b, c]) => <div key={a} className="bg-white p-4"><p className="text-soft">{a}</p><p className="text-[1.9rem] font-semibold leading-tight">{b}</p><p className="text-sm text-soft">{c}</p></div>)}</div>
    <dl className="mt-4 grid grid-cols-2 gap-x-6 border-b sm:grid-cols-3 lg:grid-cols-5">{small.map(([a, b, h]) => <div key={a} className="flex justify-between gap-3 border-t py-2"><dt className="text-soft">{h ? <Link className="hover:underline" href={h}>{a}</Link> : a}</dt><dd className="font-semibold">{b}</dd></div>)}</dl>
    <div className="mt-5 grid gap-5 xl:grid-cols-2"><Columns title={`Sales by ${d.step}`} rows={d.trend} label={label} series={[{ k: "retail", name: "Retail", color: C1 }, { k: "wholesale", name: "Wholesale", color: C2 }]} />{k.gross_profit && <Columns title={`Gross profit by ${d.step}`} rows={d.trend} label={label} series={[{ k: "profit", name: "Gross profit", color: C1 }]} />}
      <Bars title="Best-selling products" rows={d.products} name={(x) => `${x.product_name}, ${x.variant_label ?? ""}`} value={(x) => Number(x.gross)} /><Bars title="Sales by category" rows={d.categories} name={(x) => x.category_name} value={(x) => Number(x.gross)} more={(x) => `${x.share}%`} /><Bars title="Top customers" rows={d.customers} name={(x) => x.customer_name} value={(x) => Number(x.gross)} more={(x) => `${x.orders} orders`} /><Bars title="How customers paid" rows={d.payments} name={(x) => METHOD[x.payment_method] ?? x.payment_method} value={(x) => Number(x.gross)} /></div>
  </div>;
}

export function InsightsScreen() {
  const g = useGet("/insights"), { can } = useAdmin(), router = useRouter();
  const [sel, setSel] = useState<Record<number, boolean>>({});
  const d = g.data;
  if (!d) return <><Head title="Insights and reorder" /><Wait err={g.err} retry={g.load} /></>;
  const item: Col = { h: "Item", c: (r) => <><span className="font-medium">{r.name}</span> {r.label}<span className="block text-sm text-soft">{r.sku}</span></> };
  const T = ({ title, note, rows, cols, empty }: { title: string; note: string; rows: any[]; cols: Col[]; empty: string }) => <section className="mt-8"><h2 className="text-xl">{title}</h2><p className="mb-2 text-soft">{note}</p><div className="panel max-h-[460px] overflow-auto">{rows.length ? <table className="table"><thead><tr>{cols.map((c, i) => <th key={i} className={c.num ? "num" : ""}>{c.h}</th>)}</tr></thead><tbody>{rows.map((r, i) => <tr key={i}>{cols.map((c, n) => <td key={n} className={c.num ? "num whitespace-nowrap" : ""}>{c.c(r)}</td>)}</tr>)}</tbody></table> : <p className="p-5 text-soft">{empty}</p>}</div></section>;
  const picked = d.reorder.filter((r: any) => sel[r.variant_id]);
  return <div><Head title="Insights and reorder" note="Based on the last 90 days of confirmed sales.">{can("purchases.manage") && <button className="btn btn-main" disabled={!picked.length} onClick={() => { sessionStorage.setItem("po_draft", JSON.stringify(picked)); router.push("/admin/purchases/new"); }}>Start purchase order{picked.length > 0 && ` (${picked.length})`}</button>}</Head>
    {T({ title: "Order these soon", note: "Covers the supplier's delivery time plus 30 days of sales, less what you have and what is already on order.", rows: d.reorder, empty: "Nothing needs reordering.", cols: [{ h: "", c: (r) => <input type="checkbox" aria-label={`Select ${r.sku}`} className="h-[18px] w-[18px] accent-forest" checked={!!sel[r.variant_id]} onChange={(e) => setSel({ ...sel, [r.variant_id]: e.target.checked })} /> }, item, { h: "Available", num: true, c: (r) => r.available }, { h: "Sold in 30 days", num: true, c: (r) => r.sold_30 }, { h: "Days left", num: true, c: (r) => r.days_left ?? "No recent sales" }, { h: "On order", num: true, c: (r) => r.on_order }, { h: "Suggested", num: true, c: (r) => <strong>{r.suggested} {r.unit}</strong> }, ...(d.reorder[0]?.spend ? [{ h: "Cost", num: true, c: (r: any) => rupees(r.spend) }] : [])] })}
    <div className="grid gap-x-6 xl:grid-cols-2">{T({ title: "Selling fast", note: "Most units sold in the last 30 days.", rows: d.fast, empty: "No sales in the last 30 days.", cols: [item, { h: "Sold", num: true, c: (r) => `${r.sold_30} ${r.unit}` }, { h: "Days left", num: true, c: (r) => r.days_left }] })}
      {d.margin.length > 0 && T({ title: "Most profitable", note: "Gross profit before GST over 90 days.", rows: d.margin, empty: "", cols: [item, { h: "Profit", num: true, c: (r) => rupees(r.profit) }, { h: "Margin", num: true, c: (r) => `${r.margin}%` }] })}
      {T({ title: "Not selling", note: "In stock for 60 days or more with no sale in 90 days.", rows: d.slow, empty: "Everything in stock has sold recently.", cols: [item, { h: "In stock", num: true, c: (r) => `${r.available} ${r.unit}` }, ...(d.slow[0]?.value ? [{ h: "Money tied up", num: true, c: (r: any) => rupees(r.value) }] : [])] })}
      {T({ title: "Unusual stock removals", note: "Manual removals of a fifth or more of an item's stock in the last 30 days.", rows: d.unusual, empty: "No unusual removals.", cols: [{ h: "When", c: (r) => r.at }, item, { h: "Change", num: true, c: (r) => Number(r.quantity) }, { h: "Reason", c: (r) => `${r.reason} (${r.by})` }] })}</div>
    <div className="mt-8"><Columns title="Sales by month" rows={d.season} label={(x) => new Date(x.month + "-01T00:00:00Z").toLocaleString("en-IN", { month: "short", year: "2-digit", timeZone: "UTC" })} series={[{ k: "gross", name: "Sales with GST", color: C1 }]} /></div></div>;
}

export function ReportsScreen() {
  const r = useRange(), sp = useSearchParams(), router = useRouter();
  const list = useGet("/reports");
  const key = sp.get("report") ?? "sales";
  const g = useGet(`/reports/${key}?from=${r.from}&to=${r.to}`);
  const d = g.data;
  const show = (v: any, kind: string) => v === null || v === "" ? "" : kind === "money" ? rupees(v, true) : kind === "qty" ? Number(v).toLocaleString("en-IN") : kind === "text" && /^[a-z]+(_[a-z]+)+$/.test(v) ? words(v) : v;
  const sum = (k: string) => d.rows.reduce((a: number, x: any) => a + Number(x[k] ?? 0), 0);
  return <div><Head title="Reports"><Range r={r} /></Head><div className="mb-4 flex flex-wrap items-center gap-3"><select className="field !w-auto" aria-label="Report" value={key} onChange={(e) => { const p = new URLSearchParams(sp.toString()); p.set("report", e.target.value); router.replace(`?${p}`); }}>{list.data?.data.map((x: any) => <option key={x.key} value={x.key}>{x.title}</option>)}</select>{["xlsx", "csv", "pdf"].map((f) => <a key={f} className="btn btn-line btn-sm" href={`/api/v1/admin/reports/${key}?from=${r.from}&to=${r.to}&format=${f}`}>{f === "xlsx" ? "Excel" : f.toUpperCase()}</a>)}</div>
    {!d ? <Wait err={g.err} retry={g.load} /> : <div className={`panel overflow-auto ${g.busy ? "opacity-60" : ""}`}>{d.rows.length ? <table className="table"><thead><tr>{d.columns.map((c: string[]) => <th key={c[0]} className={["money", "qty", "int"].includes(c[2]) ? "num" : ""}>{c[1]}</th>)}</tr></thead><tbody>{d.rows.slice(0, 500).map((x: any, i: number) => <tr key={i}>{d.columns.map((c: string[]) => <td key={c[0]} className={["money", "qty", "int"].includes(c[2]) ? "num whitespace-nowrap" : ""}>{show(x[c[0]], c[2])}</td>)}</tr>)}{d.columns.some((c: string[]) => c[2] === "money") && <tr className="font-semibold">{d.columns.map((c: string[], i: number) => <td key={c[0]} className="num">{c[2] === "money" && !["cost_price"].includes(c[0]) ? rupees(sum(c[0]), true) : i === 0 ? <span className="block text-left">Total</span> : ""}</td>)}</tr>}</tbody></table> : <p className="p-8 text-center text-soft">Nothing to report for these dates.</p>}</div>}{d && d.rows.length > 500 && <p className="mt-2 text-soft">Showing the first 500 rows. Download the report for all {d.rows.length}.</p>}</div>;
}
