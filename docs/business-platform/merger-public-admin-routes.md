# Public and admin entry points
User decision: the future landing page lives at /; for now render a static Coming Soon view. /admin remains the single authenticated BusinessAdmin management entry, including Bisnis Saya, Mitra Bisnis and existing operational menus. /login is unchanged for admin authentication, /akses remains separately protected by the existing sandbox buyer guard.
No new public signup, checkout, links to admin, scripts, external dependencies, provider calls, launch date or customer claims. Existing noindex/no-store and CSP headers remain. Added HTTP checks for public home, stylesheet and admin redirect; not executed here.
Change only on branch v3, no production deployment, no changes to main, Original database, payment or bot. LIVE guards unchanged.
