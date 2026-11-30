(() => {
  "use strict";

  const body = document.body;
  const page = body.dataset.page;
  const projectPrefix = body.dataset.projectPrefix || "..";
  const nested = page === "admin";
  const pagePrefix = nested ? "../" : "";
  const assetPrefix = `${pagePrefix}assets/`;
  const apiUrl = `${projectPrefix}/secure_portal/public/api.php`;
  const portalUrl = `${projectPrefix}/secure_portal/public/index.php`;
  let main = document.querySelector("#app-content");
  let session = null;
  let csrf = "";

  const titles = {
    home: "AgriAssist",
    dashboard: "Dashboard",
    identify: "Rice Pest Identification",
    library: "Pest Library",
    history: "Identification History",
    community: "Community Agricultural Support",
    tips: "Agricultural Tips",
    alerts: "Pest Alerts",
    profile: "Farmer Profile",
    admin: "Admin Dashboard",
    security: "Security Monitoring Dashboard",
  };
  const navItems = [
    ["dashboard.html", "Dashboard", "▦", "dashboard"],
    ["identify.html", "Pest Identification", "⌕", "identify"],
    ["pest-library.html", "Pest Library", "▤", "library"],
    ["community.html", "Community Support", "♧", "community"],
    ["tips.html", "Agricultural Tips", "✳", "tips"],
    ["alerts.html", "Pest Alerts", "♧", "alerts"],
    ["history.html", "My History", "◷", "history"],
    ["profile.html", "Settings", "⚙", "profile"],
  ];

  const esc = (value) => String(value ?? "").replace(/[&<>"']/g, (char) => ({
    "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;",
  })[char]);
  const dateText = (value) => value ? new Date(String(value).replace(" ", "T") + (String(value).includes("Z") ? "" : "Z")).toLocaleString() : "—";
  const asset = (path) => `${assetPrefix}${path}`;
  const imageUrl = (path) => {
    if (!path) return "";
    if (/^https?:\/\//i.test(path)) return "";
    const clean = String(path).replace(/^\/+/, "");
    if (!/^[a-zA-Z0-9_./% -]+$/.test(clean) || clean.split("/").includes("..")) return "";
    return `${apiUrl}?action=media&path=${encodeURIComponent(clean)}`;
  };
  const pageHref = (file) => `${pagePrefix}${file}`;

  async function request(action, options = {}) {
    const url = new URL(apiUrl, window.location.href);
    url.searchParams.set("action", action);
    if (options.query) {
      Object.entries(options.query).forEach(([key, value]) => {
        if (value) url.searchParams.set(key, value);
      });
    }
    const headers = new Headers(options.headers || {});
    if (options.method && options.method !== "GET") {
      headers.set("X-CSRF-Token", csrf);
      if (!(options.body instanceof FormData)) headers.set("Content-Type", "application/json");
    }
    const response = await fetch(url, {
      method: options.method || "GET",
      credentials: "same-origin",
      headers,
      body: options.body instanceof FormData ? options.body : options.body ? JSON.stringify(options.body) : undefined,
    });
    let payload;
    try { payload = await response.json(); } catch { throw new Error(`Unexpected server response (${response.status}).`); }
    if (!response.ok) {
      if (response.status === 401) window.location.assign(pageHref("login.html"));
      throw new Error(payload.message || `Request failed (${response.status}).`);
    }
    return payload.data;
  }

  function showToast(message, isError = false) {
    document.querySelector(".toast")?.remove();
    const toast = document.createElement("div");
    toast.className = `toast${isError ? " error" : ""}`;
    toast.setAttribute("role", isError ? "alert" : "status");
    toast.textContent = message;
    document.body.append(toast);
    window.setTimeout(() => toast.remove(), 4500);
  }

  function showModal(title, content) {
    document.querySelector(".portal-modal")?.remove();
    const modal = document.createElement("div");
    modal.className = "portal-modal";
    modal.innerHTML = `<div class="portal-modal-backdrop" data-modal-close></div><section class="portal-modal-card" role="dialog" aria-modal="true" aria-labelledby="modal-title"><button class="modal-close" type="button" data-modal-close aria-label="Close dialog">×</button><h2 id="modal-title">${title}</h2><div class="modal-content">${content}</div></section>`;
    document.body.append(modal);
    modal.querySelectorAll("[data-modal-close]").forEach((item) => item.addEventListener("click", () => modal.remove()));
  }

  function shell(content, authenticated) {
    const who = session?.user || {};
    const roleLabel = who.user_type || (who.role === "admin" ? "Administrator" : "AgriAssist member");
    const now = new Date();
    const dashboardGreeting = now.getHours() < 12 ? "Good Morning" : now.getHours() < 18 ? "Good Afternoon" : "Good Evening";
    const firstName = (who.full_name || who.username || "Farmer").split(" ")[0];
    const headerLinks = authenticated
      ? page === "dashboard"
        ? `<div class="dashboard-topbar-tools"><time datetime="${new Date().toISOString()}">${esc(new Date().toLocaleDateString(undefined, { month: "long", day: "numeric", year: "numeric" }))}<span>${esc(new Date().toLocaleDateString(undefined, { weekday: "long" }))}</span></time><a class="notification-link" href="${pageHref("alerts.html")}" aria-label="View pest alerts">♧<span class="sr-only">Pest alerts</span></a></div>`
        : `<a href="${pageHref("dashboard.html")}">Home</a><a href="${pageHref("profile.html")}" data-hide-mobile>Profile</a>`
      : page === "home"
        ? `<a href="${pageHref("index.html")}">Home</a><a href="${pageHref("identify.html")}">Identify</a><a href="${pageHref("pest-library.html")}">Library</a><a href="${pageHref("tips.html")}">Tips</a><a href="${pageHref("community.html")}">Community</a><a href="#about">About</a><a class="top-link-login" href="${pageHref("login.html")}">Login</a><a class="top-link-register" href="${pageHref("register.html")}">Register</a>`
        : `<a href="${pageHref("index.html")}">Home</a><a href="${pageHref("register.html")}" data-hide-mobile>Register</a><a href="${pageHref("login.html")}">Log-in</a>`;
    const menu = authenticated ? `
      <aside class="sidebar" id="app-sidebar">
        <a class="brand sidebar-brand" href="${pageHref("dashboard.html")}"><span class="brand-mark" aria-hidden="true"><svg viewBox="0 0 32 32"><path d="M27.2 4.7C17.9 5.2 9.5 7.3 6 13.4c-2.6 4.5-.9 10.1 3.8 11.6 6.1 1.9 11.5-4 12.5-12.5-4.9 4.8-8.5 8.3-12.6 10.3C12.8 14.3 18.5 9.6 27.2 4.7Z" fill="currentColor"/></svg></span><span>AgriAssist</span></a>
        <div class="sidebar-user">
          <img class="avatar" src="${asset("images/farmer_profile.png")}" alt="">
          <div><strong>${esc(who.full_name || who.username || "AgriAssist member")}</strong><span>${esc(roleLabel)}</span></div>
        </div>
        <nav class="side-nav" aria-label="Main navigation">
          ${navItems.map(([href, label, icon, key]) => `<a class="${page === key ? "active" : ""}" href="${pageHref(href)}"><span class="nav-icon" aria-hidden="true">${icon}</span>${label}</a>`).join("")}
          ${who.role === "admin" ? `<a class="${page === "admin" ? "active" : ""}" href="${pageHref("admin/index.html")}"><span class="nav-icon" aria-hidden="true">♙</span>Admin Dashboard</a><a class="${page === "security" ? "active" : ""}" href="${pageHref("security-monitoring.html")}"><span class="nav-icon" aria-hidden="true">▣</span>Security Monitoring</a>` : ""}
        </nav>
        <div class="side-bottom"><form method="post" action="${portalUrl}?page=logout"><input type="hidden" name="csrf_token" value="${esc(csrf)}"><button class="logout-button" type="submit">↪ &nbsp; Log-out</button></form></div>
      </aside>` : "";
    if (authenticated) {
      return `<div class="app-layout">${menu}<div class="app-main">
        <header class="topbar app-topbar"><button class="menu-toggle" type="button" aria-label="Open navigation" aria-expanded="false">☰</button>
          <div class="topbar-context"><span class="topbar-leaf" aria-hidden="true">❧</span><div><strong>${page === "dashboard" ? `${dashboardGreeting}, ${esc(firstName)}!` : esc(titles[page] || "AgriAssist")}</strong><small>${page === "dashboard" ? "Here's an overview of your farming activity." : "Rice farming support"}</small></div></div>
          <nav class="top-links" aria-label="Account navigation">${headerLinks}</nav>
        </header><div class="main-content" id="main-content"><main id="app-content">${content}</main></div>
        <footer class="site-footer">© 2026 AgriAssist. All rights reserved.</footer>
      </div></div>`;
    }
    return `<div class="public-site">
      <header class="topbar ${page === "home" ? "landing-topbar" : "public-topbar"}">
        <a class="brand" href="${pageHref("index.html")}"><span class="brand-mark" aria-hidden="true"><svg viewBox="0 0 32 32"><path d="M27.2 4.7C17.9 5.2 9.5 7.3 6 13.4c-2.6 4.5-.9 10.1 3.8 11.6 6.1 1.9 11.5-4 12.5-12.5-4.9 4.8-8.5 8.3-12.6 10.3C12.8 14.3 18.5 9.6 27.2 4.7Z" fill="currentColor"/></svg></span><span>AgriAssist</span></a>
        <nav class="top-links" aria-label="Main navigation">${headerLinks}</nav>
      </header>
      <div class="main-content public-content ${page === "home" ? "landing-content" : ""}"><main id="app-content">${content}</main></div>
      <footer class="site-footer">© 2026 AgriAssist. All rights reserved.</footer>
    </div>`;
  }

  function heading(title, description = "") {
    const bannerPage = ["library", "community", "tips", "alerts", "history"].includes(page)
      ? ` page-heading-${page}`
      : "";
    return `<header class="page-heading${bannerPage}"><div><h1>${esc(title)}</h1>${description ? `<p>${esc(description)}</p>` : ""}</div></header>`;
  }

  function empty(message) { return `<div class="empty">${esc(message)}</div>`; }
  function card(title, content) { return `<section class="card"><h2>${esc(title)}</h2>${content}</section>`; }
  function notice(message, kind = "") { return `<div class="notice ${kind}">${esc(message)}</div>`; }

  async function renderHome() {
    let stats = null;
    let alert = null;
    let error = "";
    try { [stats, alert] = await Promise.all([request("public-stats"), request("public-alert")]); }
    catch (exception) { error = exception.message; }
    const alertSlug = alert?.title
      ? Object.keys(pestImage).find((slug) => `${alert.title} ${alert.content}`.toLowerCase().includes(slug.replaceAll("-", " ")))
      : "";
    const alertImage = alertSlug ? asset(pestImage[alertSlug]) : "";
    const alertContent = alert?.title
      ? `<span class="pill ${String(alert.severity).toLowerCase()}">${esc(alert.severity)}</span>${alertImage ? `<img class="home-alert-image" src="${alertImage}" alt="">` : ""}<div><h3>${esc(alert.title)}</h3><p>${esc(alert.content)}</p></div><a class="text-link" href="${pageHref("alerts.html")}">View pest alerts <span aria-hidden="true">→</span></a>`
      : `<p>${error ? "The latest pest alert could not be loaded." : "No active pest alerts are available right now."}</p><a class="text-link" href="${pageHref("alerts.html")}">Explore pest alerts <span aria-hidden="true">→</span></a>`;
    const statItems = [
      ["♧", stats ? esc(stats.registered_farmers) : "—", "Registered farmers"],
      ["⌕", stats ? esc(stats.identifications) : "—", "Pest identifications"],
      ["▤", stats ? esc(stats.pests) : "—", "Pest library entries"],
      ["♧", stats ? esc(stats.active_alerts) : "—", "Active alerts"],
    ];
    main.innerHTML = `${error ? notice(`Some live homepage information is unavailable: ${error}`, "warning") : ""}
      <section class="hero landing-hero" id="home">
        <div class="landing-copy"><h1>AgriAssist: A Machine Learning-Based Rice Pest Identification and Community Agricultural Support</h1>
          <p>Identify rice pests using AI, learn from expert tips, and connect with a farming community for healthier and higher yields.</p>
          <div class="actions"><a class="button" href="${pageHref("register.html")}">Get Started <span aria-hidden="true">→</span></a><a class="button secondary" href="${pageHref("identify.html")}"><span aria-hidden="true">▷</span> Watch Demo</a></div>
        </div>
        <div class="landing-visual" aria-label="Rice plants and AI-powered pest identification">
          <img class="landing-leaf-image" src="${asset("images/rice_leaf_closeup.png")}" alt="Close-up of healthy rice leaves">
          <div class="landing-pest-wrap"><img class="landing-pest-image" src="${asset("images/rice_pest_hero.png")}" alt="Rice pest on a leaf"><div class="landing-visual-caption"><strong>AI-Powered Pest<br>Identification</strong></div></div>
        </div>
      </section>
      <nav class="feature-strip" aria-label="AgriAssist services">
        <a href="${pageHref("identify.html")}"><span aria-hidden="true">▣</span><strong>AI Pest Identification</strong></a>
        <a href="${pageHref("tips.html")}"><span aria-hidden="true">♧</span><strong>Expert Farming Tips</strong></a>
        <a href="${pageHref("community.html")}"><span aria-hidden="true">♟</span><strong>Active Community</strong></a>
        <a href="${pageHref("alerts.html")}"><span aria-hidden="true">♧</span><strong>Pest Alerts</strong></a>
        <a href="${pageHref("pest-library.html")}"><span aria-hidden="true">❧</span><strong>Sustainable Farming</strong></a>
      </nav>
      <section class="home-highlights" id="about">
        <article class="card home-about"><div><h2><span aria-hidden="true">❧</span> Why Use AgriAssist?</h2><p>A smart, community-driven platform to identify rice pests early, find reliable guidance, and make informed farm decisions.</p></div><ul><li>Fast &amp; Accurate Detection</li><li>Practical Farming Guidance</li><li>Community Knowledge Sharing</li></ul></article>
        <article class="card home-alert"><h2><span aria-hidden="true">♧</span> Latest Pest Alert</h2><div class="home-alert-content">${alertContent}</div></article>
      </section>
      <section class="home-stats" aria-label="AgriAssist community statistics">
        ${statItems.map(([icon, value, label]) => `<div class="home-stat"><span aria-hidden="true">${icon}</span><div><strong>${value}</strong><small>${label}</small></div></div>`).join("")}
      </section>
      ${error ? `<p class="home-data-note" role="status">Live statistics are temporarily unavailable; values will appear when the service is connected.</p>` : ""}`;
  }

  async function renderDashboard() {
    const who = session.user;
    main.innerHTML = `<p class="muted">Loading your farm activity…</p>`;
    const data = await request("dashboard");
    const distribution = Array.isArray(data.pest_distribution) ? data.pest_distribution : [];
    const distributionTotal = distribution.reduce((sum, item) => sum + Number(item.value || 0), 0);
    const palette = ["#129466", "#ffae19", "#3298eb", "#a842d6", "#7d8b8b"];
    let angle = 0;
    const segments = distribution.map((item, index) => {
      const value = Number(item.value || 0);
      const start = angle;
      angle += distributionTotal ? value / distributionTotal * 360 : 0;
      return `${palette[index % palette.length]} ${start}deg ${angle}deg`;
    });
    const donut = segments.length ? `conic-gradient(${segments.join(", ")})` : "conic-gradient(#e4eee8 0deg 360deg)";
    const analytics = Array.isArray(data.analytics) ? data.analytics : [];
    const maxValue = Math.max(1, ...analytics.map((item) => Number(item.value || 0)));
    const chartPoints = analytics.map((item, index) => {
      const x = 34 + (index * 532) / Math.max(analytics.length - 1, 1);
      const y = 148 - (Number(item.value || 0) / maxValue) * 112;
      return `${x.toFixed(1)},${y.toFixed(1)}`;
    });
    const linePath = chartPoints.map((point, index) => `${index ? "L" : "M"}${point}`).join(" ");
    const firstPoint = chartPoints[0]?.split(",") || ["34", "148"];
    const lastPoint = chartPoints[chartPoints.length - 1]?.split(",") || ["566", "148"];
    const areaPath = `${linePath} L${lastPoint[0]},166 L${firstPoint[0]},166 Z`;
    const chartLabels = analytics.map((item) => `<span>${esc(new Date(`${item.period}T12:00:00`).toLocaleDateString(undefined, { month: "short", day: "numeric" }))}</span>`).join("");
    const recentActivity = Array.isArray(data.recent_activity) ? data.recent_activity : [];
    const activityItems = recentActivity.length ? recentActivity.map((item) => {
      const isIdentification = item.activity_type === "identification";
      const label = isIdentification
        ? `You identified a rice pest (${item.title})`
        : `New community post: “${item.title}”`;
      return `<li class="activity-item"><span class="activity-icon" aria-hidden="true">${isIdentification ? "❧" : "▤"}</span><div><strong>${esc(label)}</strong><time>${esc(dateText(item.created_at))}</time></div></li>`;
    }).join("") : `<li class="dashboard-empty">Your recent activity will appear here as you use AgriAssist.</li>`;
    const alertItems = (data.latest_alerts || []).map((item) => {
      const slug = Object.keys(pestImage).find((key) => `${item.title} ${item.content}`.toLowerCase().includes(key.replaceAll("-", " ")));
      const thumbnail = slug ? `<img src="${asset(pestImage[slug])}" alt="">` : `<span class="alert-thumbnail" aria-hidden="true">♧</span>`;
      return `<a class="dashboard-alert" href="${pageHref("alerts.html")}">${thumbnail}<span class="dashboard-alert-copy"><strong>${esc(item.title)}</strong><small>${esc(item.content)}</small></span><span class="pill ${String(item.severity).toLowerCase()}">${esc(item.severity)}</span></a>`;
    }).join("") || `<p class="dashboard-empty">No active pest alerts.</p>`;
    const quickActions = [
      ["identify.html", "▣", "Identify Rice Pest", "Upload an image", "green"],
      ["pest-library.html", "▤", "Pest Library", "Explore pest info", "blue"],
      ["history.html", "◷", "View My History", "Check past records", "purple"],
      ["community.html", "♟", "Community Support", "Ask & share", "orange"],
    ].map(([href, icon, title, subtitle, color]) => `<a class="quick-action ${color}" href="${pageHref(href)}"><span aria-hidden="true">${icon}</span><strong>${title}</strong><small>${subtitle}</small></a>`).join("");
    const profile = data.farm_profile || {};
    main.innerHTML = `<section class="dashboard-stats" aria-label="Farm activity statistics">
        ${[
          ["❧", data.identifications, "Identifications", "green"],
          ["▤", data.pests, "Pests in Library", "blue"],
          ["▣", data.community_posts, "Community Posts", "purple"],
          ["♧", data.active_alerts, "Active Alerts", "red"],
        ].map(([icon, value, label, color]) => `<article class="dashboard-stat ${color}"><span class="stat-icon" aria-hidden="true">${icon}</span><div><strong>${esc(value)}</strong><small>${esc(label)}</small>${label === "Identifications" ? `<em>${esc(data.identifications_this_week)} this week</em>` : ""}</div></article>`).join("")}
      </section>
      <section class="dashboard-primary-grid">
        <article class="dashboard-panel analytics-panel"><header class="panel-heading"><h2>▥ &nbsp;Identification Analytics</h2><span>Last 7 days</span></header>
          ${analytics.length ? `<div class="analytics-content"><div class="line-chart"><svg viewBox="0 0 600 190" role="img" aria-label="Daily identifications over the last seven days"><defs><linearGradient id="chart-fill" x1="0" x2="0" y1="0" y2="1"><stop offset="0" stop-color="#35aa77" stop-opacity=".28"/><stop offset="1" stop-color="#35aa77" stop-opacity=".03"/></linearGradient></defs><path class="chart-area" d="${areaPath}"/><path class="chart-line" d="${linePath}"/>${chartPoints.map((point) => `<circle cx="${point.split(",")[0]}" cy="${point.split(",")[1]}" r="4"/>`).join("")}</svg><div class="chart-labels">${chartLabels}</div></div><div class="analytics-summary"><div><span>❧</span><small>Most Detected Pest</small><strong>${esc(distribution[0]?.label || "No predictions yet")}</strong><small>${distribution[0] ? `${esc(distribution[0].value)} identification${Number(distribution[0].value) === 1 ? "" : "s"}` : "Your analyzed images will appear here"}</small></div><div><span>✓</span><small>Total Identifications</small><strong>${esc(data.identifications)}</strong><small>Recorded for your account</small></div></div></div>` : `<p class="dashboard-empty">No identification analytics are available yet.</p>`}
        </article>
        <article class="dashboard-panel distribution-panel"><header class="panel-heading"><h2>◉ &nbsp;Pest Distribution</h2></header>
          ${distributionTotal ? `<div class="distribution-content"><div class="donut-chart" role="img" aria-label="Pest distribution chart" style="background:${donut}"><span><strong>${esc(distributionTotal)}</strong><small>Total</small></span></div><ul class="distribution-legend">${distribution.map((item, index) => `<li><i style="--legend-color:${palette[index % palette.length]}"></i><span>${esc(item.label || "Unlisted pest")}</span><strong>${esc(item.value)} <small>(${(Number(item.value) / distributionTotal * 100).toFixed(1)}%)</small></strong></li>`).join("")}</ul></div>` : `<p class="dashboard-empty">Pest distribution will appear after your first successful identification.</p>`}
        </article>
        <article class="dashboard-panel weather-panel"><header class="panel-heading"><h2>☼ &nbsp;Weather &amp; Farm Conditions</h2><span>${esc(profile.location || who.location || "Farm location not set")}</span></header>
          <div class="farm-conditions"><span class="weather-icon" aria-hidden="true">☁</span><div><strong>Weather unavailable</strong><p>${esc(data.weather?.message || "No weather service is configured.")}</p></div></div>
          <dl><div><dt>Rice variety</dt><dd>${esc(profile.rice_variety || "Not recorded")}</dd></div><div><dt>Growth stage</dt><dd>${esc(profile.rice_growth_stage || "Not recorded")}</dd></div><div><dt>Farm area</dt><dd>${profile.farm_area_ha ? `${esc(profile.farm_area_ha)} ha` : "Not recorded"}</dd></div></dl>
        </article>
      </section>
      <section class="dashboard-secondary-grid">
        <div class="dashboard-column">
          <article class="dashboard-panel quick-actions-panel"><header class="panel-heading"><h2>ϟ &nbsp;Quick Actions</h2></header><div class="quick-actions">${quickActions}</div></article>
          <article class="dashboard-panel activity-panel"><header class="panel-heading"><h2>◷ &nbsp;Recent Activity</h2><a href="${pageHref("history.html")}">View all →</a></header><ul class="activity-list">${activityItems}</ul></article>
        </div>
        <div class="dashboard-column">
          <article class="dashboard-panel alerts-panel"><header class="panel-heading"><h2>♧ &nbsp;Latest Pest Alerts</h2><a href="${pageHref("alerts.html")}">View all →</a></header><div class="dashboard-alert-list">${alertItems}</div></article>
          <a class="dashboard-banner" href="${pageHref("identify.html")}"><span aria-hidden="true">❧</span><div><strong>Healthy Rice, Brighter Future</strong><small>Monitor. Identify. Protect.</small></div></a>
        </div>
      </section>`;
  }

  const pestImage = {
    "brown-planthopper": "images/pests/brown_planthopper (2).png",
    "green-leafhopper": "images/pests/green_leafhopper.png",
    "leaf-folder": "images/pests/rice_leaf_folder.png",
    "rice-bug": "images/pests/rice_bug.png",
    "stem-borer": "images/pests/rice_stem_borer.png",
    "whorl-maggot": "images/pests/Whorl Maggot.png",
  };

  async function renderLibrary() {
    main.innerHTML = `<div class="loading">Loading the pest library…</div>`;
    const pests = await request("pests");
    const categories = [...new Set(pests.map((pest) => pest.category).filter(Boolean))];
    const card = (pest) => `<article class="library-card" data-category="${esc(pest.category || "Other")}" data-search="${esc([pest.common_name,pest.scientific_name,pest.description,pest.symptoms,pest.management].join(" ").toLowerCase())}">
      ${pestImage[pest.slug] ? `<img class="library-card-image" src="${asset(pestImage[pest.slug])}" alt="${esc(pest.common_name)}" loading="lazy">` : `<div class="library-card-image image-placeholder" aria-hidden="true">❧</div>`}
      <div class="library-card-body"><div class="card-topline"><span class="pill">${esc(pest.category || "Rice pest")}</span><button class="icon-button" type="button" data-library-save="${esc(pest.slug)}" aria-label="Save ${esc(pest.common_name)}">♡</button></div>
      <h2>${esc(pest.common_name)}</h2><p class="scientific-name"><em>${esc(pest.scientific_name || "Scientific name not recorded")}</em></p>
      <p>${esc(pest.description || "No description recorded.")}</p><button class="button library-details" type="button" data-library-details="${esc(pest.slug)}">View Details <span aria-hidden="true">→</span></button></div></article>`;
    main.innerHTML = `${heading("Pest Library", "Learn about common rice pests, their damage, and how to manage them effectively.")}
      <section class="library-banner"><div><h2>Rice Pest Library</h2><p>Verified pest information for healthier rice fields.</p></div></section>
      <div class="library-toolbar"><label class="search-wrap"><span aria-hidden="true">⌕</span><input class="search-input" id="pest-search" type="search" placeholder="Search pests, symptoms, or management…" aria-label="Search pests"></label>
      <div class="library-counts"><span><strong>${pests.length}</strong><small>Pest species</small></span><span><strong>${categories.length}</strong><small>Categories</small></span><span><strong>✓</strong><small>Verified guides</small></span></div></div>
      <div class="filter-row" id="pest-filters"><button class="filter-button active" type="button" data-filter="all">All</button>${categories.map((category) => `<button class="filter-button" type="button" data-filter="${esc(category)}">${esc(category)}</button>`).join("")}</div>
      <div class="library-grid" id="pest-grid">${pests.length ? pests.map(card).join("") : empty("The pest library is empty.")}</div>`;
    const applyFilters = () => {
      const query = document.querySelector("#pest-search").value.trim().toLowerCase();
      const active = document.querySelector("#pest-filters .filter-button.active")?.dataset.filter || "all";
      document.querySelectorAll(".library-card").forEach((item) => {
        item.hidden = Boolean(query && !item.dataset.search.includes(query)) || (active !== "all" && item.dataset.category !== active);
      });
    };
    document.querySelector("#pest-search").addEventListener("input", applyFilters);
    document.querySelectorAll("#pest-filters .filter-button").forEach((button) => button.addEventListener("click", () => {
      document.querySelectorAll("#pest-filters .filter-button").forEach((item) => item.classList.remove("active"));
      button.classList.add("active");
      applyFilters();
    }));
    document.querySelectorAll("[data-library-details]").forEach((button) => button.addEventListener("click", () => {
      const pest = pests.find((item) => item.slug === button.dataset.libraryDetails);
      if (!pest) return;
      showModal(`${esc(pest.common_name)} <small>${esc(pest.scientific_name || "Scientific name not recorded")}</small>`,
        `<p>${esc(pest.description || "No description recorded.")}</p><h3>Symptoms</h3><p>${esc(pest.symptoms || "No symptoms recorded.")}</p><h3>Recommended management</h3><p>${esc(pest.management || "Consult a qualified local agricultural specialist.")}</p>`);
    }));
    document.querySelectorAll("[data-library-save]").forEach((button) => button.addEventListener("click", () => {
      showToast("Saving pest bookmarks is not enabled by the current database schema.", true);
    }));
  }

  async function renderTips() {
    main.innerHTML = `<div class="loading">Loading agricultural tips…</div>`;
    const tips = await request("tips");
    const categories = ["Planting", "Pest Control", "Fertilizer", "Water Management", "Harvesting"].filter((category) => tips.some((tip) => tip.category === category));
    main.innerHTML = `${heading("Agricultural Tips", "Expert tips, best practices, and timely advice for healthier rice and higher yields.")}
      <section class="tips-banner"><div><h2>Practical Agricultural Tips for Healthier Rice and Higher Yields</h2><p>Use verified guidance to manage pests, improve crop care, and make better farm decisions.</p></div></section>
      <div class="tip-highlights"><span>❧ <b>Pest Management</b><small>Control and prevent rice pests</small></span><span>♧ <b>Crop Care</b><small>Healthy and resilient rice plants</small></span><span>◌ <b>Resource Use</b><small>Efficient water and fertilizer use</small></span><span>↗ <b>Higher Yield</b><small>Practical tips for better harvest</small></span></div>
      <div class="tips-toolbar"><label class="search-wrap"><span aria-hidden="true">⌕</span><input class="search-input" id="tips-search" type="search" placeholder="Search tips (e.g., planting, fertilizer, pest control)…" aria-label="Search tips"></label></div>
      <div class="filter-row" id="tips-filters"><button class="filter-button active" type="button" data-filter="all">All</button>${categories.map((category) => `<button class="filter-button" type="button" data-filter="${esc(category)}">${esc(category)}</button>`).join("")}</div>
      <div class="tip-grid redesigned-tip-grid" id="tips-grid">${tips.length ? tips.map((tip) => `<article class="card tip-card" data-category="${esc(tip.category || "Other")}" data-search="${esc([tip.title, tip.content, tip.category].join(" ").toLowerCase())}"><div class="tip-card-image" aria-hidden="true">❧</div><div class="tip-card-body"><span class="pill">${esc(tip.category || "Farm guidance")}</span><h2>${esc(tip.title)}</h2><p>${esc(tip.content.slice(0, 170))}${tip.content.length > 170 ? "…" : ""}</p><div class="tip-meta"><small>${esc(dateText(tip.created_at))}</small><button class="button" type="button" data-tip-details="${esc(String(tip.id))}">Read More <span aria-hidden="true">→</span></button></div></div></article>`).join("") : empty("No published tips are available.")}</div>
      <aside class="reminders-card"><h2>Seasonal Reminders</h2><p>Use the latest guidance for your crop stage and local conditions.</p><ul><li>Inspect fields regularly for pests.</li><li>Maintain proper water levels.</li><li>Apply inputs at the recommended stage.</li><li>Keep field records updated.</li></ul></aside>`;
    const applyFilters = () => {
      const query = document.querySelector("#tips-search").value.trim().toLowerCase();
      const active = document.querySelector("#tips-filters .filter-button.active")?.dataset.filter || "all";
      document.querySelectorAll(".tip-card").forEach((item) => { item.hidden = Boolean(query && !item.dataset.search.includes(query)) || (active !== "all" && item.dataset.category !== active); });
    };
    document.querySelector("#tips-search").addEventListener("input", applyFilters);
    document.querySelectorAll("#tips-filters .filter-button").forEach((button) => button.addEventListener("click", () => {
      document.querySelectorAll("#tips-filters .filter-button").forEach((item) => item.classList.remove("active"));
      button.classList.add("active");
      applyFilters();
    }));
    document.querySelectorAll("[data-tip-details]").forEach((button) => button.addEventListener("click", () => {
      const tip = tips.find((item) => String(item.id) === button.dataset.tipDetails);
      if (tip) showModal(esc(tip.title), `<span class="pill">${esc(tip.category || "Farm guidance")}</span><p>${esc(tip.content)}</p><small class="muted">${esc(dateText(tip.created_at))}</small>`);
    }));
  }

  async function renderAlerts() {
    main.innerHTML = `<div class="loading">Loading pest alerts…</div>`;
    const alerts = await request("alerts");
    const severities = [...new Set(alerts.map((item) => item.severity).filter(Boolean))];
    const latest = alerts.reduce((value, item) => !value || new Date(item.created_at) > new Date(value.created_at) ? item : value, null);
    const alertCard = (item) => {
      const slug = Object.keys(pestImage).find((key) => `${item.title} ${item.content}`.toLowerCase().includes(key.replaceAll("-", " ")));
      const image = slug ? asset(pestImage[slug]) : asset("images/rice_pest_hero.png");
      return `<article class="alert-card" data-severity="${esc(item.severity || "INFO")}" data-search="${esc([item.title,item.content,item.severity].join(" ").toLowerCase())}"><img src="${image}" alt="" loading="lazy"><div class="alert-card-body"><div class="alert-title-row"><span class="severity-dot ${String(item.severity).toLowerCase()}"></span><h2>${esc(item.title)}</h2><span class="pill ${String(item.severity).toLowerCase()}">${esc(item.severity || "INFO")}</span></div><p>${esc(item.content)}</p><div class="alert-meta"><span>▣ ${esc(dateText(item.created_at))}</span><span>⌖ Location not recorded</span></div></div><button class="icon-button alert-save" type="button" aria-label="Save alert">♡</button><button class="button alert-details" type="button" data-alert-details="${esc(String(item.id))}">View Details <span aria-hidden="true">→</span></button></article>`;
    };
    main.innerHTML = `${heading("Pest Alerts", "Stay updated on pest outbreaks, risks, and important advisories for your rice fields.")}
      <section class="alerts-banner"><div><h2>Rice Pest Alerts</h2><p>Stay informed with current advisories recorded by AgriAssist.</p></div></section>
      <div class="alert-stats"><span>♧ <strong>${alerts.length}</strong><small>Active Alerts</small></span><span>⚠ <strong>${alerts.filter((item) => ["HIGH", "IMPORTANT"].includes(String(item.severity).toUpperCase())).length}</strong><small>High Risk Areas</small></span><span>⌖ <strong>—</strong><small>Affected Barangays</small></span><span>▣ <strong>${latest ? esc(new Date(latest.created_at).toLocaleDateString()) : "—"}</strong><small>Last Updated</small></span></div>
      <div class="alert-toolbar"><label class="search-wrap"><span aria-hidden="true">⌕</span><input id="alert-search" class="search-input" type="search" placeholder="Search alerts (e.g., planthopper, outbreak)…" aria-label="Search alerts"></label><select id="alert-type" aria-label="Filter alert type"><option value="all">All Types</option>${severities.map((item) => `<option value="${esc(item)}">${esc(item)}</option>`).join("")}</select><select id="alert-date" aria-label="Filter alert date"><option value="all">All Time</option><option value="7">Last 7 days</option><option value="30">Last 30 days</option></select></div>
      <div class="alert-list" id="alert-list">${alerts.length ? alerts.map(alertCard).join("") : empty("There are no active pest alerts.")}</div>`;
    const applyFilters = () => {
      const query = document.querySelector("#alert-search").value.trim().toLowerCase();
      const severity = document.querySelector("#alert-type").value;
      const days = document.querySelector("#alert-date").value;
      const cutoff = days === "all" ? 0 : Date.now() - Number(days) * 86400000;
      document.querySelectorAll(".alert-card").forEach((item) => {
        const source = alerts.find((alert) => String(alert.id) === item.querySelector("[data-alert-details]")?.dataset.alertDetails);
        item.hidden = Boolean(query && !item.dataset.search.includes(query)) || (severity !== "all" && item.dataset.severity !== severity) || Boolean(cutoff && source && new Date(source.created_at).getTime() < cutoff);
      });
    };
    ["#alert-search", "#alert-type", "#alert-date"].forEach((selector) => document.querySelector(selector).addEventListener("input", applyFilters));
    document.querySelectorAll("[data-alert-details]").forEach((button) => button.addEventListener("click", () => {
      const item = alerts.find((alert) => String(alert.id) === button.dataset.alertDetails);
      if (item) showModal(esc(item.title), `<span class="pill ${String(item.severity).toLowerCase()}">${esc(item.severity || "INFO")}</span><p>${esc(item.content)}</p><small class="muted">${esc(dateText(item.created_at))}</small><p class="muted">Affected location: not recorded in the current alert data.</p>`);
    }));
    document.querySelectorAll(".alert-save").forEach((button) => button.addEventListener("click", () => showToast("Saving alert bookmarks is not enabled by the current database schema.", true)));
  }

  async function renderHistory() {
    main.innerHTML = `<div class="loading">Loading your history…</div>`;
    const records = await request("history");
    const types = [...new Set(records.map((item) => item.common_name || item.predicted_label).filter(Boolean))];
    const average = records.length ? (records.reduce((sum, item) => sum + Number(item.confidence || 0), 0) / records.length).toFixed(1) : "0.0";
    const card = (item) => `<article class="history-card" data-pest="${esc(item.common_name || item.predicted_label)}" data-search="${esc([item.common_name,item.predicted_label,item.scientific_name].join(" ").toLowerCase())}" data-date="${esc(item.created_at)}">${imageUrl(item.image_filename) ? `<img src="${esc(imageUrl(item.image_filename))}" alt="${esc(item.common_name || item.predicted_label)}" loading="lazy">` : `<div class="history-image-placeholder">❧</div>`}<div class="history-card-info"><h2>${esc(item.common_name || item.predicted_label)}</h2><p class="scientific-name"><em>${esc(item.scientific_name || "Scientific name not recorded")}</em></p><small>▣ ${esc(dateText(item.created_at))}</small></div><span class="confidence-pill">◎ ${esc(Number(item.confidence).toFixed(1))}% Confidence</span><button class="button history-details" type="button" data-history-details="${esc(String(item.id))}">View Details <span aria-hidden="true">→</span></button><button class="icon-button history-delete" type="button" data-history-delete="${esc(String(item.id))}" aria-label="Delete identification">▥</button></article>`;
    main.innerHTML = `${heading("Identification History", "View and manage your past pest identifications.")}
      <section class="history-banner"><div><h2>Identification History</h2><p>Your saved image analyses and model results.</p></div></section>
      <div class="history-stats"><span>▱ <strong>${records.length}</strong><small>Total Identifications</small></span><span>♧ <strong>${types.length}</strong><small>Pest Types Detected</small></span><span>♢ <strong>${average}%</strong><small>Average Confidence</small></span><span>▣ <strong>${records.filter((item) => new Date(item.created_at).getMonth() === new Date().getMonth() && new Date(item.created_at).getFullYear() === new Date().getFullYear()).length}</strong><small>This Month</small></span></div>
      <div class="history-toolbar"><label class="search-wrap"><span aria-hidden="true">⌕</span><input id="history-search" class="search-input" type="search" placeholder="Search history (e.g., pest name)…" aria-label="Search identification history"></label><select id="history-pest" aria-label="Filter pest"><option value="all">All Pests</option>${types.map((item) => `<option value="${esc(item)}">${esc(item)}</option>`).join("")}</select><input id="history-date" type="date" aria-label="Filter date"></div>
      <div class="history-list" id="history-list">${records.length ? records.map(card).join("") : empty("No identification records yet.")}</div>`;
    const applyFilters = () => {
      const query = document.querySelector("#history-search").value.trim().toLowerCase();
      const pest = document.querySelector("#history-pest").value;
      const date = document.querySelector("#history-date").value;
      document.querySelectorAll(".history-card").forEach((item) => { item.hidden = Boolean(query && !item.dataset.search.includes(query)) || (pest !== "all" && item.dataset.pest !== pest) || Boolean(date && !item.dataset.date.startsWith(date)); });
    };
    ["#history-search", "#history-pest", "#history-date"].forEach((selector) => document.querySelector(selector).addEventListener("input", applyFilters));
    document.querySelectorAll("[data-history-details]").forEach((button) => button.addEventListener("click", () => {
      const item = records.find((record) => String(record.id) === button.dataset.historyDetails);
      if (item) showModal(esc(item.common_name || item.predicted_label), `<p><em>${esc(item.scientific_name || "Scientific name not recorded")}</em></p><p>Confidence: <strong>${esc(item.confidence)}%</strong></p><p>Detections: ${esc(item.detection_count)}</p><p>Model: ${esc(item.model_name || "Recorded model")}</p><p>${esc(item.management || "No management guidance was saved with this record.")}</p>`);
    }));
    document.querySelectorAll("[data-history-delete]").forEach((button) => button.addEventListener("click", async () => {
      if (!window.confirm("Delete this identification record? This cannot be undone.")) return;
      button.disabled = true;
      try { await request("history", {method:"DELETE", query:{id:button.dataset.historyDelete}}); showToast("Identification record deleted."); await renderHistory(); }
      catch (error) { showToast(error.message, true); button.disabled = false; }
    }));
  }

  async function renderIdentify() {
    main.innerHTML = `${heading("Pest Identification", "Detect early, prevent damage. Upload a clear rice leaf or pest image for analysis.")}
      <div class="identify-layout"><section class="identify-upload-card card"><form id="identify-form">
        <label class="upload-dropzone" for="identify-image"><span class="upload-icon" aria-hidden="true">☁</span><strong>Upload a rice leaf image<br>or take a photo</strong><span class="button">Choose Image</span><small>Supported formats: JPG, PNG, WEBP · Max file size: 5 MB</small></label>
        <input id="identify-image" name="image" type="file" accept="image/jpeg,image/png,image/webp" required class="visually-hidden">
        <img id="image-preview" class="image-preview identify-preview" alt="Selected image preview">
        <div class="form-actions"><button class="button" type="submit">⌕ &nbsp; Identify Pest</button><span class="status" id="identify-status" role="status"></span></div>
      </form><div id="identify-result"></div></section>
      <aside class="identify-hero" aria-label="Rice leaf identification message"><strong>Detect Early,<br>Prevent Damage</strong><span></span></aside></div>
      <div class="identify-benefits"><span>ϟ <b>Fast Identification</b><small>Get results in seconds</small></span><span>◎ <b>High Accuracy</b><small>AI-powered pest detection</small></span><span>❧ <b>Rice-Focused</b><small>Trained for common rice pests</small></span></div>
      <div class="identify-lower"><section class="card sample-card"><h2>Sample Images</h2><div class="sample-grid">${Object.entries(pestImage).slice(0, 4).map(([slug, path]) => `<button type="button" class="sample-item" data-sample-slug="${esc(slug)}"><img src="${asset(path)}" alt=""><span>${esc(slug.replaceAll("-", " "))}</span></button>`).join("")}</div></section><aside class="card tips-card"><h2>💡 Identification Tips</h2><ul><li>Use a clear and well-lit photo of the leaf.</li><li>Focus on affected areas, spots, lesions, or pests.</li><li>Avoid blurry or low-resolution images.</li><li>Use JPG, PNG, or WEBP format up to 5 MB.</li></ul></aside></div>
      <section class="card how-it-works"><h2>⚙ How It Works</h2><div><span><b>1. Upload Image</b><small>Choose or take a photo of the rice leaf.</small></span><i>→</i><span><b>2. Analyze</b><small>Our AI examines the image and identifies the pest.</small></span><i>→</i><span><b>3. Get Results</b><small>View the detected pest, details, and recommended actions.</small></span></div></section>`;
    const input = document.querySelector("#identify-image");
    const preview = document.querySelector("#image-preview");
    let previewUrl = "";
    const selectFile = (file) => {
      if (!file) return;
      if (previewUrl) URL.revokeObjectURL(previewUrl);
      if (file.size > 5 * 1024 * 1024 || !["image/jpeg","image/png","image/webp"].includes(file.type)) {
        input.value = "";
        preview.classList.remove("visible");
        showToast("Choose a JPG, PNG or WEBP image up to 5 MB.", true);
        return;
      }
      const transfer = new DataTransfer();
      transfer.items.add(file);
      input.files = transfer.files;
      previewUrl = URL.createObjectURL(file);
      preview.src = previewUrl;
      preview.classList.add("visible");
      document.querySelector("#identify-result").replaceChildren();
    };
    input.addEventListener("change", () => {
      selectFile(input.files[0]);
    });
    const dropzone = document.querySelector(".upload-dropzone");
    ["dragenter", "dragover"].forEach((eventName) => dropzone.addEventListener(eventName, (event) => { event.preventDefault(); dropzone.classList.add("dragging"); }));
    ["dragleave", "drop"].forEach((eventName) => dropzone.addEventListener(eventName, (event) => { event.preventDefault(); dropzone.classList.remove("dragging"); }));
    dropzone.addEventListener("drop", (event) => selectFile(event.dataTransfer.files[0]));
    document.querySelectorAll("[data-sample-slug]").forEach((button) => button.addEventListener("click", () => {
      showToast("Sample images are for visual guidance. Choose your own field image to run identification.");
    }));
    document.querySelector("#identify-form").addEventListener("submit", async (event) => {
      event.preventDefault();
      const button = event.currentTarget.querySelector("button");
      const status = document.querySelector("#identify-status");
      const result = document.querySelector("#identify-result");
      button.disabled = true; status.textContent = "Analyzing image…"; status.className = "status";
      try {
        const formData = new FormData(event.currentTarget);
        const response = await request("identify", {method:"POST", body:formData});
        const prediction = response.prediction;
        const detections = prediction.detections || [];
        let pest = null;
        try {
          const pests = await request("pests");
          pest = pests.find((item) => item.slug === prediction.slug || item.common_name === prediction.label);
        } catch (_error) { /* The prediction is still valid when reference details are unavailable. */ }
        result.innerHTML = `<section class="result-card"><div class="result-image-wrap"><img src="${esc(preview.src)}" alt="Uploaded rice pest image"></div><div class="result-summary"><span class="pill">${prediction.detected ? "Detected Pest" : "No supported pest detected"}</span><h2>${esc(prediction.label)}</h2><p class="scientific-name"><em>${esc(pest?.scientific_name || "Scientific name not recorded")}</em></p><div class="confidence-ring"><strong>${esc(prediction.confidence)}%</strong><small>Confidence</small></div></div><div class="result-details"><h3>About this pest</h3><p>${esc(pest?.description || "The prediction service did not return a description for this result.")}</p><h3>Recommended Management</h3><p>${esc(pest?.management || "Consult a qualified agricultural specialist for management guidance.")}</p>${detections.length ? `<details><summary>${detections.length} detection(s) recorded</summary><ul class="result-list">${detections.map((detection) => `<li><strong>${esc(detection.label)}</strong> — ${esc(detection.confidence)}%</li>`).join("")}</ul></details>` : ""}<div class="form-actions"><button class="button secondary" type="button" data-identify-again>Identify Another Image</button><a class="button" href="${pageHref("pest-library.html")}">View Pest Details</a></div></div></section>`;
        document.querySelector("[data-identify-again]").addEventListener("click", () => { input.value = ""; preview.classList.remove("visible"); result.replaceChildren(); status.textContent = ""; });
        status.textContent = "Prediction saved to your history."; status.className = "status success";
      } catch (error) {
        status.textContent = error.message; status.className = "status error";
      } finally { button.disabled = false; }
    });
  }

  async function renderCommunity() {
    main.innerHTML = `<div class="loading">Loading community posts…</div>`;
    const posts = await request("community");
    main.innerHTML = `${heading("Community Support", "Share questions, experiences, and solutions with fellow rice farmers.")}
      <section class="community-banner"><div><h2>Farmers' Community Hub</h2><p>Share questions, experiences, and solutions with fellow rice farmers.</p></div></section>
      <div class="community-layout"><div><div class="community-toolbar"><label class="search-wrap"><span aria-hidden="true">⌕</span><input class="search-input" id="community-search" type="search" placeholder="Search posts, topics, or farmers…" aria-label="Search community"></label><button class="button" type="button" id="create-post-toggle">＋ Create Post</button></div>
      <div class="filter-row" id="community-filters"><button class="filter-button active" type="button" data-filter="all">All Posts</button><button class="filter-button" type="button" data-filter="Questions">Questions</button><button class="filter-button" type="button" data-filter="Experiences">Experiences</button><button class="filter-button" type="button" data-filter="Success Stories">Success Stories</button><button class="filter-button" type="button" data-filter="Announcements">Announcements</button></div>
      <section class="card create-post-card" id="create-post-card" hidden><h2>Create a post</h2><form id="community-form" class="form-grid">
        <div class="field"><label for="post-title">Title <b class="required">*</b></label><input id="post-title" name="title" maxlength="180" required></div>
        <div class="field"><label for="post-category">Category</label><select id="post-category" name="category"><option>Questions</option><option>Experiences</option><option>Success Stories</option><option>Announcements</option></select></div>
        <div class="field full"><label for="post-content">Post <b class="required">*</b></label><textarea id="post-content" name="content" maxlength="10000" required></textarea></div>
        <div class="field full"><label for="post-image">Image attachment (optional)</label><input id="post-image" name="image" type="file" accept="image/jpeg,image/png,image/webp"><small class="muted">JPG, PNG or WEBP up to 5 MB.</small></div>
        <div class="field full"><button class="button" type="submit">Publish post</button><span id="community-status" class="status" role="status"></span></div>
      </form></section>
      <div class="community-stats"><span><strong>${posts.length}</strong><small>Posts</small></span><span><strong>${new Set(posts.map((post) => post.full_name)).size}</strong><small>Contributors</small></span><span><strong>${new Set(posts.map((post) => post.category)).size}</strong><small>Topics</small></span></div>
      <div class="post-grid" id="community-posts">${posts.length ? posts.map((post) => {
        const img = imageUrl(post.image_path);
        return `<article class="card community-post" data-category="${esc(post.category)}" data-search="${esc([post.title,post.content,post.full_name,post.category].join(" ").toLowerCase())}">${img ? `<img class="post-image" src="${esc(img)}" alt="Attachment to ${esc(post.title)}" loading="lazy">` : ""}<div class="post-author"><img class="avatar" src="${asset("images/farmer_profile.png")}" alt=""><div><strong>${esc(post.full_name)}</strong><small>${esc(post.user_type)} · ${esc(dateText(post.created_at))}</small></div></div><span class="pill">${esc(post.category)}</span><h2>${esc(post.title)}</h2><p>${esc(post.content)}</p><div class="post-actions"><span>♡ Like</span><span>▢ Comments</span><span>↩ Reply</span></div></article>`;
      }).join("") : empty("No community posts yet. You can start the conversation.")}</div></div>
      <aside class="community-sidebar"><section class="card"><h2>Quick Actions</h2><button class="quick-link" type="button" data-quick-post>❔ Ask a Question <span>›</span></button><button class="quick-link" type="button" data-quick-post>❧ Share an Experience <span>›</span></button><button class="quick-link" type="button" data-quick-post>♛ Post a Success Story <span>›</span></button></section><section class="card trending-card"><h2>Trending Topics</h2>${posts.slice(0, 5).map((post) => `<p>#${esc(post.category.replaceAll(" ", ""))}<span>${esc(post.title.slice(0, 22))}</span></p>`).join("") || `<p>No topics yet.</p>`}</section></aside></div>`;
    document.querySelector("#create-post-toggle").addEventListener("click", () => { const form = document.querySelector("#create-post-card"); form.hidden = !form.hidden; if (!form.hidden) form.scrollIntoView({ behavior: "smooth", block: "start" }); });
    document.querySelectorAll("[data-quick-post]").forEach((button) => button.addEventListener("click", () => { document.querySelector("#create-post-card").hidden = false; document.querySelector("#post-category").value = button.textContent.includes("Question") ? "Questions" : "Experiences"; document.querySelector("#create-post-card").scrollIntoView({ behavior: "smooth" }); }));
    const applyPostFilters = () => { const query = document.querySelector("#community-search").value.trim().toLowerCase(); const active = document.querySelector("#community-filters .active")?.dataset.filter || "all"; document.querySelectorAll(".community-post").forEach((item) => { item.hidden = Boolean(query && !item.dataset.search.includes(query)) || (active !== "all" && item.dataset.category !== active); }); };
    document.querySelector("#community-search").addEventListener("input", applyPostFilters);
    document.querySelectorAll("#community-filters .filter-button").forEach((button) => button.addEventListener("click", () => { document.querySelectorAll("#community-filters .filter-button").forEach((item) => item.classList.remove("active")); button.classList.add("active"); applyPostFilters(); }));
    document.querySelector("#community-form").addEventListener("submit", async (event) => {
      event.preventDefault();
      const form = event.currentTarget;
      const file = form.elements.image.files[0];
      if (file && (file.size > 5 * 1024 * 1024 || !["image/jpeg","image/png","image/webp"].includes(file.type))) {
        document.querySelector("#community-status").textContent = "Choose a JPG, PNG or WEBP image up to 5 MB.";
        return;
      }
      const status = document.querySelector("#community-status");
      const button = form.querySelector("button");
      button.disabled = true; status.textContent = "Publishing…";
      try { await request("community", {method:"POST", body:new FormData(form)}); showToast("Your post was published."); await renderCommunity(); }
      catch (error) { status.textContent = error.message; status.className = "status error"; button.disabled = false; }
    });
  }

  async function renderProfile() {
    main.innerHTML = `<div class="loading">Loading your farm profile…</div>`;
    const [profile, activity] = await Promise.all([request("profile"), request("dashboard")]);
    const stages = ["Seedling","Tillering","Panicle initiation","Booting","Flowering","Grain filling","Maturity","Not currently planted"];
    const pests = await request("pests");
    const pestOptions = pests.map((pest) => `<option value="${esc(pest.slug)}" ${pest.slug === profile.primary_pest_concern ? "selected" : ""}>${esc(pest.common_name)}</option>`).join("");
    const field = (name, label, value, type = "text", required = false, extra = "") => `<div class="field"><label for="profile-${name}">${esc(label)}${required ? ' <b class="required">*</b>' : ""}</label><input id="profile-${name}" name="${name}" type="${type}" value="${esc(value)}" ${required ? "required" : ""} ${extra}></div>`;
    const fullName = profile.full_name || `${profile.first_name} ${profile.family_name}`;
    main.innerHTML = `${heading("Profile & Settings", "Manage your verified profile and AgriAssist account preferences.")}
      <div class="profile-layout"><div><section class="profile-card card"><div class="profile-cover"><button class="cover-camera" type="button" aria-label="Profile cover image unavailable">▣</button></div><div class="profile-identity"><div class="profile-avatar-wrap"><img class="profile-avatar" src="${asset("images/farmer_profile.png")}" alt=""><button class="avatar-camera" type="button" aria-label="Profile photo upload unavailable">▣</button></div><div><h2>${esc(fullName)}</h2><span class="pill">♧ ${esc(profile.user_type)}</span></div></div><div class="profile-summary"><div><span>♟</span><strong>Full Name</strong><b>${esc(fullName)}</b></div><div><span>♟</span><strong>Username</strong><b>${esc(profile.username)}</b></div><div><span>✉</span><strong>Email Address</strong><b>${esc(profile.email)}</b></div><div><span>♧</span><strong>Role</strong><b>${esc(profile.user_type)}</b></div><div><span>⌖</span><strong>Location</strong><b>${esc(profile.location)}</b></div></div></section>
      <section class="card activity-summary"><h2>▥ &nbsp;My Activity</h2><div><span><strong>${esc(activity.identifications ?? 0)}</strong><small>Identifications</small></span><span><strong>—</strong><small>Saved Tips</small></span><span><strong>${esc(activity.community_posts ?? 0)}</strong><small>Community Posts</small></span><span><strong>${esc(new Date(profile.created_at).toLocaleDateString())}</strong><small>Member Since</small></span></div></section></div>
      <div class="profile-side"><section class="card settings-card"><h2>⚙ &nbsp;Account Settings</h2><button type="button" data-profile-action="password"><strong>🔑 &nbsp;Change Password</strong><small>Update your account password</small><span>›</span></button><button type="button" data-profile-action="email"><strong>✉ &nbsp;Update Email</strong><small>Email changes require verified OTP flow</small><span>›</span></button><button type="button" data-profile-action="location"><strong>⌖ &nbsp;Update Location</strong><small>Update your current location</small><span>›</span></button></section><section class="card settings-card"><h2>♧ &nbsp;Preferences</h2><button type="button" class="preference-row" data-unsupported-preference><strong>♧ &nbsp;Pest Alert Notifications</strong><small>Preference storage is not available</small><span class="toggle off"></span></button><button type="button" class="preference-row" data-unsupported-preference><strong>♧ &nbsp;Agricultural Tips Updates</strong><small>Preference storage is not available</small><span class="toggle off"></span></button><button type="button" class="preference-row" data-unsupported-preference><strong>♧ &nbsp;Community Activity</strong><small>Preference storage is not available</small><span class="toggle off"></span></button></section></div></div>
      <form class="card profile-edit-form" id="profile-form" hidden><h2>Edit Profile</h2><div class="form-grid">
        ${field("first_name","First Name",profile.first_name,"text",true,"maxlength=\"27\"")}
        ${field("middle_name","Middle Name (optional)",profile.middle_name || "","text",false,"maxlength=\"27\"")}
        ${field("family_name","Family Name",profile.family_name,"text",true,"maxlength=\"27\"")}
        ${field("name_extension","Name Extension (optional)",profile.name_extension || "","text",false,"maxlength=\"27\"")}
        ${field("username","Username",profile.username,"text",true,"readonly")}
        ${field("email","Email Address",profile.email,"email",true,"readonly")}
        <div class="field"><label for="profile-user_type">AgriAssist Role <b class="required">*</b></label><select id="profile-user_type" name="user_type"><option ${profile.user_type==="Farmer"?"selected":""}>Farmer</option><option ${profile.user_type==="Agricultural Worker"?"selected":""}>Agricultural Worker</option><option ${profile.user_type==="Community Member"?"selected":""}>Community Member</option></select></div>
        ${field("location","Farm / Community Location",profile.location,"text",true,"maxlength=\"160\"")}
        ${field("farm_area_ha","Farm Area (hectares)",profile.farm_area_ha,"number",true,"min=\"0.0001\" max=\"999999.9999\" step=\"0.0001\"")}
        ${field("rice_variety","Rice Variety",profile.rice_variety,"text",true,"maxlength=\"80\"")}
        <div class="field"><label for="profile-rice_growth_stage">Current Rice Growth Stage <b class="required">*</b></label><select id="profile-rice_growth_stage" name="rice_growth_stage">${stages.map((s)=>`<option ${s===profile.rice_growth_stage?"selected":""}>${esc(s)}</option>`).join("")}</select></div>
        <div class="field"><label for="profile-primary_pest_concern">Primary Pest Concern <span class="muted">(optional)</span></label><select id="profile-primary_pest_concern" name="primary_pest_concern"><option value="">Not specified</option><option value="none" ${profile.primary_pest_concern==="none"?"selected":""}>None</option><option value="unsure" ${profile.primary_pest_concern==="unsure"?"selected":""}>Not sure</option>${pestOptions}</select></div>
        <div class="field full"><button class="button" type="submit">Save profile</button><span id="profile-status" class="status" role="status"></span><p class="muted">Email address and username are read-only here to protect verified account identity.</p></div>
      </div></form><div class="profile-actions"><button class="button" type="button" id="edit-profile">✎ &nbsp; Update Profile</button><a class="button secondary" href="${portalUrl}?page=change">🔑 &nbsp; Change Password</a><form method="post" action="${portalUrl}?page=logout"><input type="hidden" name="csrf_token" value="${esc(csrf)}"><button class="button danger" type="submit">↪ &nbsp; Logout</button></form></div>`;
    document.querySelector("#edit-profile").addEventListener("click", () => { const form = document.querySelector("#profile-form"); form.hidden = !form.hidden; if (!form.hidden) form.scrollIntoView({ behavior: "smooth", block: "start" }); });
    document.querySelectorAll("[data-profile-action]").forEach((button) => button.addEventListener("click", () => {
      if (button.dataset.profileAction === "password") window.location.assign(`${portalUrl}?page=change`);
      else if (button.dataset.profileAction === "location") { const form = document.querySelector("#profile-form"); form.hidden = false; document.querySelector("#profile-location").focus(); }
      else showToast("Email changes are handled by the existing verified account recovery flow.", true);
    }));
    document.querySelectorAll("[data-unsupported-preference]").forEach((button) => button.addEventListener("click", () => showToast("Notification preferences are not stored by the current database schema.", true)));
    document.querySelector("#profile-form").addEventListener("submit", async (event) => {
      event.preventDefault();
      const form = event.currentTarget;
      const status = document.querySelector("#profile-status");
      const button = form.querySelector("button");
      const data = Object.fromEntries(new FormData(form).entries());
      delete data.username; delete data.email;
      button.disabled = true; status.textContent = "Saving…";
      try { const result = await request("profile", {method:"POST", body:data}); session.user = result.user; showToast("Profile updated."); status.textContent = "Saved."; status.className = "status success"; }
      catch (error) { status.textContent = error.message; status.className = "status error"; }
      finally { button.disabled = false; }
    });
  }

  async function renderSecurity() {
    main.innerHTML = `<div class="loading">Loading read-only security records…</div>`;
    const data = await request("admin/security");
    const summary = data.summary || {};
    const events = data.events || [];
    const flags = data.flags || [];
    const hourly = data.hourly_failures || [];
    const peak = Math.max(1, ...hourly.map((item) => Number(item.value) || 0));
    main.innerHTML = `${heading("Security Monitoring Dashboard", "Read-only view of actual database security events and monitoring flags.")}
      <div class="card-grid">${[["Total events",summary.total_events],["Last 24 hours",summary.events_24h],["Locked accounts",summary.locked_accounts],["Flags (7 days)",summary.active_flags]].map(([label,value])=>`<article class="card"><div class="metric">${esc(value ?? 0)}</div><div class="metric-label">${esc(label)}</div></article>`).join("")}</div>
      <div class="content-grid"><div class="stack"><section class="card"><h2>Failed logins by hour (24h)</h2>${hourly.length ? hourly.map((item)=>`<div class="chart-row"><span>${esc(item.period.slice(5))}</span><progress max="${peak}" value="${Number(item.value)||0}" aria-label="${esc(item.value)} failed logins"></progress><b>${esc(item.value)}</b></div>`).join("") : empty("No failed-login activity in the last 24 hours.")}</section>
      <section class="card"><h2>Recent security activity</h2>
        <form id="security-filter" class="filters"><input type="date" name="date_from" aria-label="Start date"><input type="date" name="date_to" aria-label="End date"><input name="event" placeholder="Exact event type"><input name="username" placeholder="Exact username"><input name="ip" placeholder="Exact IP address"><button class="button secondary" type="submit">Filter records</button></form>
        <div class="table-wrap">${events.length ? `<table><thead><tr><th>UTC time</th><th>Event</th><th>Username</th><th>IP</th><th>Details</th></tr></thead><tbody>${events.map((item)=>`<tr><td>${esc(dateText(item.created_at))}</td><td>${esc(item.event_type)}</td><td>${esc(item.username_typed)}</td><td>${esc(item.ip_address)}</td><td>${esc(item.details)}</td></tr>`).join("")}</tbody></table>` : empty("No security events match these filters.")}</div>
      </section></div><div class="stack"><section class="card"><h2>Monitoring flags</h2>${flags.length ? flags.map((flag)=>`<div class="flag-item"><strong>${esc(flag.flag_type)}</strong><p>${esc(flag.target)} · ${esc(flag.details)}</p><small class="muted">${esc(dateText(flag.created_at))}</small></div>`).join("") : empty("No monitoring flags recorded.")}</section>
      <section class="card"><h2>Top failed-login IPs (24h)</h2>${data.top_ips?.length ? data.top_ips.map((item)=>`<div class="flag-item"><strong>${esc(item.ip_address)}</strong><span class="pill">${esc(item.failures)} failures</span></div>`).join("") : empty("No recent failed-login sources.")}</section></div></div>`;
    document.querySelector("#security-filter").addEventListener("submit", async (event) => {
      event.preventDefault();
      try { const params = Object.fromEntries(new FormData(event.currentTarget).entries()); await renderSecurityWithFilter(params); }
      catch (error) { showToast(error.message, true); }
    });
  }

  async function renderSecurityWithFilter(query) {
    const data = await request("admin/security", {query});
    const bodyRows = (data.events || []).map((item)=>`<tr><td>${esc(dateText(item.created_at))}</td><td>${esc(item.event_type)}</td><td>${esc(item.username_typed)}</td><td>${esc(item.ip_address)}</td><td>${esc(item.details)}</td></tr>`).join("");
    const tbody = document.querySelector("#security-filter")?.closest(".card")?.querySelector("tbody");
    if (tbody) tbody.innerHTML = bodyRows || `<tr><td colspan="5">${esc("No security events match these filters.")}</td></tr>`;
  }

  async function renderAdmin() {
    main.innerHTML = `<div class="loading">Loading administrator records…</div>`;
    const [users, identifications] = await Promise.all([request("admin/users"), request("admin/identifications")]);
    main.innerHTML = `${heading("Admin Dashboard", "Review application records and publish agricultural information.")}
      <div class="card-grid"><article class="card"><div class="metric">${esc(users.length)}</div><div class="metric-label">Accounts</div></article><article class="card"><div class="metric">${esc(identifications.length)}</div><div class="metric-label">Recent identifications</div></article></div>
      <div class="content-grid" style="margin-top:16px"><section class="card"><h2>Publish an agricultural tip</h2><form id="tip-form" class="stack"><div class="field"><label>Title</label><input name="title" maxlength="180" required></div><div class="field"><label>Category</label><input name="category" maxlength="60" value="Pest Control" required></div><div class="field"><label>Content</label><textarea name="content" maxlength="10000" required></textarea></div><button class="button" type="submit">Save tip</button><span class="status" id="tip-status"></span></form></section>
      <section class="card"><h2>Publish a pest alert</h2><form id="alert-form" class="stack"><div class="field"><label>Title</label><input name="title" maxlength="180" required></div><div class="field"><label>Severity</label><select name="severity"><option>INFO</option><option>IMPORTANT</option><option>HIGH</option></select></div><div class="field"><label>Content</label><textarea name="content" maxlength="10000" required></textarea></div><button class="button" type="submit">Save alert</button><span class="status" id="alert-status"></span></form></section></div>
      <section class="card" style="margin-top:16px"><h2>Accounts</h2><div class="table-wrap"><table><thead><tr><th>Name</th><th>Username</th><th>Type</th><th>Verified</th><th>Role</th><th>Created</th></tr></thead><tbody>${users.map((u)=>`<tr><td>${esc(u.full_name)}</td><td>${esc(u.username)}</td><td>${esc(u.user_type)}</td><td>${u.email_verified ? "Yes" : "No"}</td><td>${esc(u.role)}</td><td>${esc(dateText(u.created_at))}</td></tr>`).join("")}</tbody></table></div></section>`;
    for (const [formId, action, statusId] of [["tip-form","admin/tips","tip-status"],["alert-form","admin/alerts","alert-status"]]) {
      document.querySelector(`#${formId}`).addEventListener("submit", async (event) => {
        event.preventDefault();
        const status = document.querySelector(`#${statusId}`);
        const button = event.currentTarget.querySelector("button");
        button.disabled = true;
        try { const result = await request(action,{method:"POST",body:Object.fromEntries(new FormData(event.currentTarget).entries())}); status.textContent = result.message; status.className = "status success"; event.currentTarget.reset(); }
        catch(error) { status.textContent = error.message; status.className = "status error"; }
        finally { button.disabled = false; }
      });
    }
  }

  function bindMenu() {
    const button = document.querySelector(".menu-toggle");
    const sidebar = document.querySelector("#app-sidebar");
    if (button && sidebar) button.addEventListener("click", () => {
      const open = sidebar.classList.toggle("open");
      button.setAttribute("aria-expanded", String(open));
    });
  }

  async function start() {
    if (!main) return;
    try {
      try {
        session = await request("session");
      } catch (error) {
        if (page !== "home") throw error;
        session = { user: null, csrf_token: "" };
      }
      csrf = session.csrf_token || "";
      const authenticated = Boolean(session.user);
      if (page !== "home" && !authenticated) {
        window.location.replace(pageHref("login.html"));
        return;
      }
      if (authenticated && (page === "home")) {
        document.body.innerHTML = `<meta http-equiv="refresh" content="0;url=${esc(pageHref("dashboard.html"))}">`;
        return;
      }
      if (page === "security" && session.user.role !== "admin") {
        window.location.replace(pageHref("dashboard.html"));
        return;
      }
      if (page === "admin" && session.user.role !== "admin") {
        window.location.replace(pageHref("dashboard.html"));
        return;
      }
      document.title = `${titles[page] || "AgriAssist"} · AgriAssist`;
      document.body.innerHTML = shell(`<main id="app-content"><div class="loading">Loading AgriAssist…</div></main>`, authenticated);
      main = document.querySelector("#app-content");
      bindMenu();
      if (page === "home") await renderHome();
      else if (page === "dashboard") await renderDashboard();
      else if (page === "identify") await renderIdentify();
      else if (page === "library") await renderLibrary();
      else if (page === "history") await renderHistory();
      else if (page === "community") await renderCommunity();
      else if (page === "tips") await renderTips();
      else if (page === "alerts") await renderAlerts();
      else if (page === "profile") await renderProfile();
      else if (page === "admin") await renderAdmin();
      else if (page === "security") await renderSecurity();
      else main.innerHTML = notice("This page is not available.", "error");
    } catch (error) {
      const content = `<section class="card"><h1>AgriAssist could not load this page</h1><p>${esc(error.message || "The service is temporarily unavailable.")}</p><p class="muted">Check that Apache, MySQL and the PHP application configuration are available.</p><a class="button secondary" href="${pageHref("index.html")}">Home</a></section>`;
      if (document.querySelector("#app-content")) document.querySelector("#app-content").innerHTML = content;
      else main.innerHTML = content;
    }
  }

  const authPage = body.dataset.authPage;
  if (authPage) {
    const destination = `${portalUrl}?page=${encodeURIComponent(authPage)}`;
    window.location.replace(destination);
    const fallback = document.querySelector("#auth-fallback");
    if (fallback) fallback.href = destination;
    return;
  }

  main && start();
})();
