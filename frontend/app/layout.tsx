import "@fontsource-variable/anek-latin/wdth.css";
import "@fontsource-variable/anek-devanagari/wdth.css";
import "@fontsource-variable/anek-gurmukhi/wdth.css";
import "./globals.css";
import type { Metadata, Viewport } from "next";
import type { ReactNode } from "react";
import { SITE, locale } from "@/lib/server";

export const metadata: Metadata = {
  metadataBase: new URL(SITE),
  title: { default: "Khurana Plywood: plywood, laminates and hardware", template: "%s | Khurana Plywood" },
  description: "Plywood by grade, thickness and size, laminates, hardware and adhesives. Retail and wholesale from Lakar Mandi.",
  openGraph: { siteName: "Khurana Plywood", type: "website", locale: "en_IN" },
};
export const viewport: Viewport = { themeColor: "#173f35", width: "device-width", initialScale: 1 };

export default async function Root({ children }: { children: ReactNode }) {
  return <html lang={await locale()}><body>{children}</body></html>;
}
