import type { Art } from "@/lib/types";

/** Drawn material samples, used until real photographs are uploaded. The same product always gets the same grain. */
function rng(seed: number) { let s = (seed * 2654435761) >>> 0 || 1; return () => { s ^= s << 13; s ^= s >>> 17; s ^= s << 5; return ((s >>> 0) % 10000) / 10000; }; }
const r1 = (n: number) => Math.round(n * 10) / 10;
export function shade(hex: string, k: number) {
  const n = parseInt(hex.slice(1), 16);
  const f = (c: number) => Math.round(k < 0 ? c * (1 + k) : c + (255 - c) * k);
  return `rgb(${f((n >> 16) & 255)} ${f((n >> 8) & 255)} ${f(n & 255)})`;
}

/** Long wavering grain with an occasional cathedral arch, the way rotary-cut veneer looks. */
function grain(seed: number, w: number, h: number, n: number) {
  const r = rng(seed + 11);
  const cx = w * (0.3 + r() * 0.4);
  const out: { d: string; o: number; w: number }[] = [];
  for (let i = 0; i < n; i++) {
    const x = (i / (n - 1)) * w;
    const near = Math.max(0, 1 - Math.abs(x - cx) / (w * 0.32));
    const bow = (x < cx ? -1 : 1) * near * w * 0.1;
    const j = (r() - 0.5) * 5;
    out.push({ d: `M${r1(x + j)} 0C${r1(x + bow + j)} ${r1(h * 0.3)} ${r1(x - bow * 0.4 + r() * 6)} ${r1(h * 0.65)} ${r1(x + j * 0.5)} ${h}`, o: r1(0.12 + r() * 0.35), w: r1(0.5 + r() * 1.3) });
  }
  return out;
}

/** The edge of a sheet: an odd number of plies, face veneers thin, cores crossing. */
export function plies(mm: number) { return Math.max(3, Math.min(17, Math.round(mm / 1.45) | 1)); }
export function PlyEdge({ mm, w, h, color, seed = 1, y = 0 }: { mm: number; w: number; h: number; color: string; seed?: number; y?: number }) {
  const n = plies(mm);
  const face = Math.min(0.5, 2.2 / n);
  const unit = h / (n - 2 + face * 2);
  const r = rng(seed * 31 + mm);
  let at = y;
  const rows = [];
  for (let i = 0; i < n; i++) {
    const hh = i === 0 || i === n - 1 ? unit * face : unit;
    const end = i % 2 === 1; // end grain: darker, with pores
    rows.push(<rect key={i} x={0} y={r1(at)} width={w} height={r1(hh + 0.4)} fill={shade(color, end ? -0.3 - r() * 0.1 : 0.16 - r() * 0.12)} />);
    if (end && hh > 3) for (let k = 0; k < w / 26; k++) rows.push(<rect key={`${i}-${k}`} x={r1(r() * w)} y={r1(at + hh * (0.2 + r() * 0.5))} width={r1(3 + r() * 9)} height={0.9} fill={shade(color, -0.55)} opacity={0.5} />);
    if (!end && r() > 0.86 && i > 0 && i < n - 1) rows.push(<rect key={`g${i}`} x={r1(r() * w)} y={r1(at + 0.3)} width={2} height={r1(hh)} fill={shade(color, -0.6)} />);
    at += hh;
  }
  return <g>{rows}</g>;
}

const W = 320, H = 260;
const metal = { nickel: ["#eceae6", "#b9b7b1", "#85837d"], brass: ["#ecd9ab", "#c5a46d", "#8a6a37"], dark: ["#6a6762", "#3b3936", "#201f1d"] };

function Hardware({ shape, seed }: { shape: string; seed: number }) {
  const m = shape === "door-handles" || shape === "curtain-rods" ? metal.brass : shape === "cabinet-handles" || shape === "screws" ? metal.dark : metal.nickel;
  const g = `m${seed}`, v = `v${seed}`;
  const defs = <defs><linearGradient id={g} x1="0" y1="0" x2="0" y2="1"><stop offset="0" stopColor={m[0]} /><stop offset=".5" stopColor={m[1]} /><stop offset="1" stopColor={m[2]} /></linearGradient><linearGradient id={v} x1="0" y1="0" x2="1" y2="0"><stop offset="0" stopColor={m[0]} /><stop offset=".45" stopColor={m[1]} /><stop offset="1" stopColor={m[2]} /></linearGradient></defs>;
  const f = `url(#${g})`, fv = `url(#${v})`, k = m[2];
  const screw = (x: number, y: number, r = 5) => <g key={`${x}${y}`}><circle cx={x} cy={y} r={r} fill={m[0]} stroke={k} strokeWidth=".8" /><path d={`M${x - r * 0.6} ${y}h${r * 1.2}M${x} ${y - r * 0.6}v${r * 1.2}`} stroke={k} strokeWidth="1.2" /></g>;
  const s: Record<string, React.ReactNode> = {
    "door-handles": <><rect x="96" y="34" width="46" height="192" rx="4" fill={fv} stroke={k} strokeWidth=".8" />{screw(119, 50)}{screw(119, 210)}<circle cx="119" cy="98" r="17" fill={f} stroke={k} strokeWidth=".8" /><path d="M119 86h92q24 0 24 12t-24 12h-92z" fill={f} stroke={k} strokeWidth=".8" /><path d="M116 162a7 7 0 1 1 6 0l3 16h-12z" fill={m[2]} /></>,
    "door-locks": <><rect x="176" y="32" width="20" height="196" rx="3" fill={fv} stroke={k} strokeWidth=".8" />{screw(186, 46, 4)}{screw(186, 214, 4)}<rect x="92" y="66" width="84" height="128" rx="3" fill={f} stroke={k} strokeWidth=".8" />{[92, 112, 132].map((y) => <rect key={y} x="196" y={y} width="34" height="12" rx="2" fill={f} stroke={k} strokeWidth=".8" />)}<circle cx="134" cy="112" r="16" fill={metal.brass[1]} stroke={metal.brass[2]} /><path d="M134 102v20" stroke={metal.brass[2]} strokeWidth="4" /><rect x="127" y="152" width="14" height="14" fill="#f8f7f3" stroke={k} /></>,
    hinges: <><circle cx="110" cy="130" r="52" fill={fv} stroke={k} strokeWidth=".8" /><circle cx="110" cy="130" r="36" fill={m[2]} opacity=".35" />{screw(110, 66, 6)}{screw(110, 194, 6)}<rect x="104" y="106" width="136" height="48" rx="5" fill={f} stroke={k} strokeWidth=".8" /><rect x="196" y="82" width="34" height="96" rx="4" fill={fv} stroke={k} strokeWidth=".8" />{screw(213, 96)}{screw(213, 164)}{screw(172, 130, 7)}</>,
    "tower-bolts": <><rect x="60" y="100" width="150" height="60" rx="4" fill={f} stroke={k} strokeWidth=".8" />{[[74, 110], [196, 110], [74, 150], [196, 150]].map(([x, y]) => screw(x, y, 4))}<rect x="40" y="120" width="214" height="20" rx="10" fill={f} stroke={k} strokeWidth=".8" /><rect x="118" y="84" width="16" height="44" rx="8" fill={fv} stroke={k} strokeWidth=".8" /><rect x="234" y="104" width="30" height="52" rx="3" fill={fv} stroke={k} strokeWidth=".8" opacity=".9" /></>,
    "cabinet-handles": <><rect x="46" y="92" width="228" height="20" rx="2" fill={f} /><rect x="46" y="112" width="228" height="10" fill={m[2]} /><rect x="58" y="154" width="150" height="18" rx="2" fill={metal.brass[1]} /><rect x="58" y="172" width="150" height="9" fill={metal.brass[2]} /></>,
    "drawer-channels": <>{[84, 146].map((y, i) => <g key={y} transform={`translate(${i * 22} 0)`}><rect x="34" y={y} width="196" height="34" rx="2" fill={f} stroke={k} strokeWidth=".8" /><rect x="86" y={y + 7} width="170" height="20" rx="1" fill={fv} stroke={k} strokeWidth=".8" />{[104, 150, 196, 240].map((x) => <circle key={x} cx={x} cy={y + 17} r="4" fill="#f8f7f3" stroke={k} />)}</g>)}</>,
    "furniture-fittings": <><circle cx="112" cy="116" r="46" fill={fv} stroke={k} strokeWidth=".8" /><circle cx="112" cy="116" r="30" fill="none" stroke={k} strokeWidth="2" /><path d="M92 116h40M112 96v40" stroke={k} strokeWidth="6" /><g transform="rotate(-24 200 160)"><rect x="150" y="152" width="100" height="10" fill={f} /><rect x="246" y="146" width="22" height="22" rx="4" fill={f} stroke={k} strokeWidth=".8" /></g><rect x="60" y="192" width="90" height="16" rx="7" fill="#c9a56f" stroke="#80563b" strokeWidth=".8" /></>,
    "curtain-rods": <><rect x="20" y="112" width="246" height="14" fill={f} /><circle cx="276" cy="119" r="19" fill={fv} stroke={k} strokeWidth=".8" /><path d="M70 126v30h-14M220 126v30h-14" stroke={k} strokeWidth="6" fill="none" />{[96, 118, 140, 162, 184].map((x) => <circle key={x} cx={x} cy="119" r="13" fill="none" stroke={m[2]} strokeWidth="3" />)}</>,
    "aluminium-profiles": <><path d="M70 176 214 74l30 0v12h-10v52h-10V86z" fill={f} /><path d="M56 186h64v10H93v36H83v-36H56z" fill={m[1]} stroke={k} /><path d="M120 186 264 84v10L120 196z" fill={m[0]} stroke={k} strokeWidth=".6" /></>,
    "common-nails": <>{[[60, 70, 8], [92, 122, -6], [70, 168, 4], [150, 96, -14], [138, 196, 10]].map(([x, y, a], i) => <g key={i} transform={`rotate(${a} ${x} ${y})`}><rect x={x} y={y - 9} width="5" height="18" rx="1.5" fill={fv} /><path d={`M${x + 5} ${y - 3}h112l12 3-12 3H${x + 5}z`} fill={f} stroke={k} strokeWidth=".5" /></g>)}</>,
    screws: <>{[[62, 78, 6], [96, 130, -7], [58, 186, 3]].map(([x, y, a], i) => <g key={i} transform={`rotate(${a} ${x} ${y})`}><path d={`M${x} ${y - 13}h4l14 9v8l-14 9h-4z`} fill={fv} /><path d={`M${x + 18} ${y - 4}h118l18 4-18 4H${x + 18}z`} fill={f} />{Array.from({ length: 13 }, (_, n) => <path key={n} d={`M${x + 34 + n * 8} ${y - 8}l5 16`} stroke={m[2]} strokeWidth="2.4" />)}</g>)}</>,
    "wall-plugs": <>{["#9a4a34", "#5e6b62", "#c5a46d"].map((c, i) => <g key={c} transform={`translate(${i * 14} ${i * 58})`}><path d="M64 58h118l22 8v12l-22 8H64z" fill={c} /><rect x="58" y="52" width="10" height="40" rx="2" fill={shade(c, -0.2)} />{[88, 108, 128, 148].map((x) => <path key={x} d={`M${x} 58l8 8M${x} 86l8-8`} stroke={shade(c, -0.4)} strokeWidth="3" />)}<path d="M150 72h54" stroke={shade(c, -0.45)} strokeWidth="2" /></g>)}</>,
    "wood-adhesives": <><path d="M82 92C70 14 250 14 238 92" fill="none" stroke="#85837d" strokeWidth="4" /><rect x="145" y="28" width="30" height="10" rx="5" fill="#80563b" /><path d="M76 92h168l-9 134a6 6 0 0 1-6 6H91a6 6 0 0 1-6-6z" fill="#f8f7f3" stroke="#b9b3a5" /><rect x="68" y="78" width="184" height="16" rx="3" fill="#e4dfd2" stroke="#b9b3a5" /><path d="M78 116h164l-5 78H83z" fill="#173f35" /><g><rect x="112" y="136" width="42" height="9" fill="#c5a46d" /><rect x="112" y="147" width="42" height="9" fill="#a8794f" /><rect x="112" y="158" width="42" height="9" fill="#c5a46d" /><rect x="112" y="169" width="42" height="9" fill="#a8794f" /></g><path d="M174 134c13 18 20 26 20 34a20 20 0 0 1-40 0c0-8 7-16 20-34z" fill="#f8f7f3" transform="translate(16 2)" /></>,
    sealants: <><g transform="rotate(28 160 130)"><rect x="120" y="86" width="60" height="136" fill="#f4f1ea" stroke="#b9b3a5" /><rect x="120" y="118" width="60" height="70" fill="#80563b" /><path d="M126 86h48l-8-14h-32z" fill="#dcd6c8" /><path d="M142 72h16l-5-54h-6z" fill="#dcd6c8" stroke="#b9b3a5" /></g></>,
    "edge-bands": <>{[74, 62, 50, 38, 26].map((r, i) => <circle key={r} cx="150" cy="124" r={r} fill={i % 2 ? "#a8794f" : "#c39a68"} stroke="#80563b" strokeWidth=".8" />)}<circle cx="150" cy="124" r="16" fill="#efebe1" stroke="#80563b" /><path d="M150 198h128v-9H168" fill="#c39a68" stroke="#80563b" strokeWidth=".8" /></>,
  };
  return <>{defs}{s[shape] ?? s["furniture-fittings"]}</>;
}

export function MaterialArt({ art, mm = 18, className = "", title }: { art: Art; mm?: number; className?: string; title?: string }) {
  const c = art.swatch || "#c8a271";
  const id = `a${art.seed}`;
  let body: React.ReactNode, bg = "#efebe1";
  if (art.material === "ply") {
    const edge = Math.max(14, Math.min(74, mm * 2.7));
    const top = H - 26 - edge;
    body = <><defs><clipPath id={id}><path d={`M46 24H${W - 46}L${W - 18} ${top}H18z`} /></clipPath></defs><g clipPath={`url(#${id})`}><rect width={W} height={H} fill={shade(c, 0.12)} />{grain(art.seed, W, H, 34).map((p, i) => <path key={i} d={p.d} stroke={shade(c, -0.35)} strokeOpacity={p.o} strokeWidth={p.w} fill="none" />)}</g><svg x="18" y={top} width={W - 36} height={edge}><PlyEdge mm={mm} w={W - 36} h={edge} color={c} seed={art.seed} /></svg></>;
  } else if (art.material === "laminate") {
    const fin = (art.finish ?? "").toLowerCase();
    bg = "#e9e5da";
    const r = rng(art.seed);
    // a sample chip, as handed over the counter
    body = <><defs><clipPath id={id}><path fillRule="evenodd" clipRule="evenodd" d="M74 20h172a6 6 0 0 1 6 6v208a6 6 0 0 1-6 6H74a6 6 0 0 1-6-6V26a6 6 0 0 1 6-6zM160 32a8 8 0 1 0 0 16 8 8 0 0 0 0-16z" /></clipPath></defs><g clipPath={`url(#${id})`}><rect width={W} height={H} fill={c} />
      {fin.includes("wood") && grain(art.seed, W, H, 46).map((p, i) => <path key={i} d={p.d} stroke={shade(c, i % 3 ? -0.4 : 0.25)} strokeOpacity={p.o + 0.12} strokeWidth={p.w} fill="none" />)}
      {fin.includes("marble") && Array.from({ length: 7 }, (_, i) => { const x = 60 + r() * 140, y = r() * 80; return <path key={i} d={`M${r1(x)} ${r1(y - 40)}c${r1(30 * r())} 50 ${r1(-40 + r() * 60)} 70 ${r1(20 + r() * 30)} 130s${r1(-20 + r() * 40)} 90 ${r1(40 * r())} 160`} stroke="#8d8a84" strokeOpacity={r1(0.15 + r() * 0.4)} strokeWidth={r1(0.6 + r() * 2.2)} fill="none" />; })}
      {fin.includes("textur") && Array.from({ length: 64 }, (_, i) => <g key={i}><path d={`M68 ${i * 4}h184`} stroke={shade(c, -0.25)} strokeOpacity={i % 2 ? 0.5 : 0.2} strokeWidth="1.6" /><path d={`M${64 + i * 4} 0v${H}`} stroke={shade(c, 0.3)} strokeOpacity={i % 3 ? 0.2 : 0.45} strokeWidth="1.4" /></g>)}
      {fin.includes("gloss") && <><path d="M68 150 190 20h40L68 196z" fill="#fff" opacity=".22" /><path d="M120 240 252 98v30L150 240z" fill="#fff" opacity=".12" /></>}</g></>;
  } else body = <Hardware shape={art.shape ?? ""} seed={art.seed} />;
  return <svg viewBox={`0 0 ${W} ${H}`} className={className} role={title ? "img" : undefined} aria-label={title} aria-hidden={title ? undefined : true} preserveAspectRatio="xMidYMid slice"><rect width={W} height={H} fill={bg} />{body}</svg>;
}

/** The mark: a K built from sheets seen edge-on. The stem is a stack of plies, the arms are two cut boards. */
export function Mark({ className = "", light = false }: { className?: string; light?: boolean }) {
  const a = light ? "#f8f7f3" : "#173f35", b = "#c5a46d";
  return <svg viewBox="0 0 48 48" className={className} aria-hidden="true">{[0, 1, 2, 3, 4, 5, 6].map((i) => <rect key={i} x="5" y={r1(4 + i * 5.86)} width="14" height="4.4" fill={i % 2 ? b : a} />)}<path d="M22 24 36 4h8L30 24z" fill={a} /><path d="M22 24h8l14 20h-8z" fill={b} /></svg>;
}
