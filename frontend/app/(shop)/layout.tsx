import type { ReactNode } from "react";
import { ShopProvider } from "@/components/ctx";
import { Footer, Header } from "@/components/chrome";
import { bootstrap, locale, serverT, SITE } from "@/lib/server";

export default async function ShopLayout({ children }: { children: ReactNode }) {
  const [boot, l, t] = await Promise.all([bootstrap(), locale(), serverT()]);
  const s = boot.settings;
  // Only facts the owner has entered go into structured data.
  const org = { "@context": "https://schema.org", "@type": "HardwareStore", name: s.store_name, url: SITE, address: { "@type": "PostalAddress", streetAddress: s.address, addressLocality: s.city ?? undefined, addressRegion: s.state ?? undefined, postalCode: s.pincode ?? undefined, addressCountry: "IN" }, telephone: s.phone ?? undefined, email: s.email ?? undefined, openingHours: s.opening_hours ?? undefined };
  return (
    <ShopProvider boot={boot} locale={l}>
      <a href="#main" className="sr-only focus:not-sr-only focus:absolute focus:z-50 focus:bg-white focus:p-3">{t("skip")}</a>
      <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: JSON.stringify(org).replace(/</g, "\\u003c") }} />
      <Header />
      <main id="main" className="min-h-[60vh]">{children}</main>
      <Footer />
    </ShopProvider>
  );
}
