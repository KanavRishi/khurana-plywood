"use client";
import { api } from "@/lib/api";

/** Opens Razorpay Checkout. The result only counts after our server has verified it. */
export async function payOnline(token: string): Promise<"paid" | "closed"> {
  const o = await api(`/orders/${token}/pay`, { method: "POST" });
  if (!(window as any).Razorpay) await new Promise<void>((ok, no) => { const s = document.createElement("script"); s.src = "https://checkout.razorpay.com/v1/checkout.js"; s.onload = () => ok(); s.onerror = () => no(new Error("The payment window could not open. Check your connection and try again.")); document.head.append(s); });
  return new Promise((done, fail) => {
    const rz = new (window as any).Razorpay({ ...o, theme: { color: "#173f35" }, modal: { ondismiss: () => done("closed") },
      handler: (r: unknown) => api(`/orders/${token}/verify-payment`, { body: r }).then(() => done("paid"), fail) });
    rz.open();
  });
}
