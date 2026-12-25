"use client";
import { useState } from "react";
import { rupees } from "@/lib/format";
// Pair checked for colour-blind separation; the table view covers the low-contrast second colour.
export const C1 = "#00785a", C2 = "#d08a1e";
const short = (n: number) => n >= 1e7 ? `₹${+(n / 1e7).toFixed(1)}Cr` : n >= 1e5 ? `₹${+(n / 1e5).toFixed(1)}L` : n >= 1e3 ? `₹${+(n / 1e3).toFixed(0)}k` : `₹${n}`;
function nice(max: number) { if (max <= 0) return 1000; const p = 10 ** Math.floor(Math.log10(max)); return [1, 2, 2.5, 5, 10].map((k) => k * p).find((x) => x >= max)!; }

export function Columns({ rows, series, label, title }: { rows: any[]; series: { k: string; name: string; color: string }[]; label: (r: any) => string; title: string }) {
  const [hot, setHot] = useState<number | null>(null), [table, setTable] = useState(false);
  const W = 720, H = 230, L = 52, B = 24, top = nice(Math.max(...rows.map((r) => series.reduce((a, s) => a + Math.max(0, Number(r[s.k])), 0)), 0));
  const bw = (W - L) / Math.max(1, rows.length), y = (v: number) => 8 + (H - B - 8) * (1 - v / top);
  const every = Math.ceil(rows.length / 8);
  return <section className="panel p-4"><div className="mb-2 flex flex-wrap items-center justify-between gap-2"><h2 className="text-lg">{title}</h2><div className="flex items-center gap-4 text-sm">{series.length > 1 && series.map((s) => <span key={s.k} className="flex items-center gap-1.5"><span className="h-3 w-3" style={{ background: s.color }} />{s.name}</span>)}<button className="link" onClick={() => setTable(!table)}>{table ? "Show chart" : "Show table"}</button></div></div>
    {table ? <div className="max-h-64 overflow-auto"><table className="table"><thead><tr><th>Period</th>{series.map((s) => <th key={s.k} className="num">{s.name}</th>)}</tr></thead><tbody>{rows.map((r, i) => <tr key={i}><td>{label(r)}</td>{series.map((s) => <td key={s.k} className="num">{rupees(r[s.k])}</td>)}</tr>)}</tbody></table></div>
      : <div className="relative"><svg viewBox={`0 0 ${W} ${H}`} className="w-full" role="img" aria-label={`${title}. Use Show table for the figures.`} onMouseLeave={() => setHot(null)}>
        {[0, 0.5, 1].map((k) => <g key={k}><line x1={L} x2={W} y1={y(top * k)} y2={y(top * k)} stroke="#dedad0" /><text x={L - 8} y={y(top * k) + 4} textAnchor="end" fontSize="12" fill="#5e5b55">{short(top * k)}</text></g>)}
        {rows.map((r, i) => { let acc = 0; const w = Math.min(26, bw * 0.68), x = L + i * bw + (bw - w) / 2; return <g key={i} onMouseEnter={() => setHot(i)}><rect x={L + i * bw} y={0} width={bw} height={H - B} fill={hot === i ? "#efebe1" : "transparent"} />{series.map((s, n) => { const v = Math.max(0, Number(r[s.k])); if (!v) return null; const y0 = y(acc), y1 = y(acc + v); acc += v; const h = Math.max(1, y0 - y1 - (n ? 2 : 0)); return <rect key={s.k} x={x} y={y1} width={w} height={h} rx={Math.min(3, w / 4)} fill={s.color} />; })}{i % every === 0 && <text x={L + i * bw + bw / 2} y={H - 6} textAnchor="middle" fontSize="12" fill="#5e5b55">{label(r)}</text>}</g>; })}
      </svg>{hot !== null && <div className="pointer-events-none absolute top-0 z-10 border bg-white px-3 py-2 text-sm" style={{ left: `${((L + hot * bw + bw / 2) / W) * 100}%`, transform: `translateX(${hot > rows.length / 2 ? "-105%" : "5%"})` }}><p className="font-semibold">{label(rows[hot])}</p>{series.map((s) => <p key={s.k} className="flex items-center gap-2 whitespace-nowrap"><span className="h-2.5 w-2.5" style={{ background: s.color }} />{s.name}: {rupees(rows[hot][s.k])}</p>)}{rows[hot].orders !== undefined && <p>{rows[hot].orders} orders</p>}</div>}</div>}</section>;
}
export function Bars({ rows, title, name, value, more }: { rows: any[]; title: string; name: (r: any) => string; value: (r: any) => number; more?: (r: any) => string }) {
  const max = Math.max(...rows.map(value), 1);
  return <section className="panel p-4"><h2 className="mb-3 text-lg">{title}</h2>{rows.length ? <ul className="space-y-2.5">{rows.map((r, i) => <li key={i}><div className="flex justify-between gap-3"><span className="min-w-0 truncate">{name(r)}</span><span className="whitespace-nowrap font-medium">{rupees(Math.round(value(r)))}{more && <span className="ml-2 font-normal text-soft">{more(r)}</span>}</span></div><div className="mt-1 h-2 bg-sand"><div className="h-2" style={{ width: `${(value(r) / max) * 100}%`, background: C1, borderRadius: "0 3px 3px 0" }} /></div></li>)}</ul> : <p className="text-soft">No sales in these dates.</p>}</section>;
}
