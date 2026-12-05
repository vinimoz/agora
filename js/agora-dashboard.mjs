(function() {
  "use strict";
  try {
    if (typeof document != "undefined") {
      var elementStyle = document.createElement("style");
      elementStyle.appendChild(document.createTextNode(".inquiry-item__item[data-v-4517a9d8] {\n  display: flex;\n  padding: 4px 0;\n}\n.inquiry-item__item.active[data-v-4517a9d8] {\n  background-color: var(--color-primary-element-light);\n}\n.inquiry-item__item[data-v-4517a9d8]:hover {\n  background-color: var(--color-background-hover);\n}\n.type-icon[data-v-4517a9d8] {\n  display: flex;\n  align-items: center;\n  justify-content: center;\n  width: 44px;\n  min-width: 44px;\n}\n.type-icon .nav-icon[data-v-4517a9d8] {\n  width: 20px;\n  height: 20px;\n}\n.item__title[data-v-4517a9d8] {\n  display: flex;\n  flex-direction: column;\n  overflow: hidden;\n}\n.item__title[data-v-4517a9d8] * {\n  display: block;\n  overflow: hidden;\n  white-space: nowrap;\n  text-overflow: ellipsis;\n}\n.item__title .item__title__description[data-v-4517a9d8] {\n  opacity: 0.5;\n}"));
      document.head.appendChild(elementStyle);
    }
  } catch (e) {
    console.error("vite-plugin-css-injected-by-js", e);
  }
})();
const R = "agora", U = "1.8.0";
import { d as b, q as a, s as q, o as p, c as v, g as l, e as _, h as s, v as e, H as I, b as D, f as C, t as g, I as S, l as w, _ as x, z as L, A as N } from "./NcEmptyContent-CDgWCt_m-Dr7c_8WJ.chunk.mjs";
import { _ as A } from "./agora-icon-CwHjZ__4.chunk.mjs";
import { c as M, d as T, N as E, s as u, L as B, g as k, I as V } from "./NcDashboardWidget-CvpYMKur-CNf-_GwU.chunk.mjs";
const z = ["href"], O = { class: "inquiry-item__item" }, W = { class: "type-icon" }, $ = { class: "item__title" }, F = { class: "item__title__title" }, G = { class: "item__title__description" }, H = b({ __name: "AgoraDashboard", setup(c) {
  const o = M(), d = { emptyContentMessage: a("agora", "No inquiries found for this category"), showMoreText: a("agora", "Relevant inquiries") }, h = w(() => o.appSettings.inquiryTypeTab || []), n = T();
  function m() {
    try {
      o.load(null, false, false);
    } catch {
      u(a("agora", "Error setting dashboard list"));
    }
  }
  function y() {
    B.debug("Loading inquiries in dashboard widget");
    try {
      n.load();
    } catch {
      u(a("agora", "Error setting dashboard list"));
    }
  }
  function f(i) {
    if (i.type) {
      const r = k(i.type, h.value);
      if (r?.icon) return r.icon;
    }
    return V.Flash;
  }
  return q(() => {
    m(), y();
  }), (i, r) => (p(), v("div", null, [l(e(E), { items: e(n).dashboardList, "empty-content-message": d.emptyContentMessage, "show-more-text": d.showMoreText, loading: e(n).inquiriesLoading }, { emptyContentIcon: _(() => [l(e(A))]), default: _(({ item: t }) => [s("a", { href: e(I)(`/apps/agora/page/inquiry/${t.id}`) }, [s("div", O, [s("div", W, [(p(), D(C(f(t)), { class: "nav-icon" }))]), s("div", $, [s("div", F, g(t.title), 1), s("div", G, g(e(S).sanitize(t.description ? t.description : e(a)("agora", "No description provided"))), 1)])])], 8, z)]), _: 1 }, 8, ["items", "empty-content-message", "show-more-text", "loading"])]));
} }), P = x(H, [["__scopeId", "data-v-4517a9d8"]]);
document.addEventListener("DOMContentLoaded", () => {
  OCA.Dashboard.register("agora", (c) => L(P).use(N).mount(c));
});
//# sourceMappingURL=agora-dashboard.mjs.map
