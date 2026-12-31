var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
/**
 * Plain-text helpers.
 *
 * @module     mod_hiveforum/common/text
 * @author     Grimwaldun <crymson.dev@gmail.com>
 * @copyright  2026 Hiveforum contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
const BLOCKS = "p, div, li, blockquote, h1, h2, h3, h4, h5, h6, tr, td, th";
const collapse = /* @__PURE__ */ __name((text) => text.replace(/\s+/g, " ").replace(/(…\s*)+/g, "\u2026 ").replace(/\s+([,.)])/g, "$1").trim(), "collapse");
function htmlExcerpt(html, max = 180) {
  const body = new DOMParser().parseFromString(html, "text/html").body;
  const whole = collapse(body.textContent ?? "");
  body.querySelectorAll("br").forEach((br) => br.replaceWith(" "));
  body.querySelectorAll(BLOCKS).forEach((el) => el.append(" "));
  body.querySelectorAll("pre").forEach((pre) => pre.replaceWith(" \u2026 "));
  let text = collapse(body.textContent ?? "");
  if (text.replace(/…/g, "").trim() === "") {
    text = whole;
  }
  if (text.length <= max) {
    return text;
  }
  const cut = text.slice(0, max);
  const space = cut.lastIndexOf(" ");
  return (space > max * 0.6 ? cut.slice(0, space) : cut).replace(/[\s,.;:…]+$/, "") + "\u2026";
}
__name(htmlExcerpt, "htmlExcerpt");
export {
  htmlExcerpt
};
//# sourceMappingURL=text.dev.js.map
