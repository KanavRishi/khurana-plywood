export const rupees = (v: string | number | null | undefined, paise = false) =>
  new Intl.NumberFormat("en-IN", { style: "currency", currency: "INR", minimumFractionDigits: paise || Number(v) % 1 !== 0 ? 2 : 0, maximumFractionDigits: 2 }).format(Number(v ?? 0));
export const plain = (v: string | number) => new Intl.NumberFormat("en-IN", { maximumFractionDigits: 3 }).format(Number(v));
const TAG = { en: "en-IN", hi: "hi-IN-u-nu-latn", pa: "pa-IN-u-nu-latn" } as const;
export const day = (iso: string, l: keyof typeof TAG = "en") => new Date(iso).toLocaleDateString(TAG[l], { day: "numeric", month: "short", year: "numeric", timeZone: "Asia/Kolkata" });
export const dayTime = (iso: string, l: keyof typeof TAG = "en") => new Date(iso).toLocaleString(TAG[l], { day: "numeric", month: "short", hour: "numeric", minute: "2-digit", timeZone: "Asia/Kolkata" });
