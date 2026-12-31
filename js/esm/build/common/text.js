/**
 * Plain-text helpers.
 *
 * @module     mod_hiveforum/common/text
 * @author     Grimwaldun <crymson.dev@gmail.com>
 * @copyright  2026 Hiveforum contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */const i="p, div, li, blockquote, h1, h2, h3, h4, h5, h6, tr, td, th",s=l=>l.replace(/\s+/g," ").replace(/(…\s*)+/g,"\u2026 ").replace(/\s+([,.)])/g,"$1").trim();function p(l,c=180){const e=new DOMParser().parseFromString(l,"text/html").body,h=s(e.textContent??"");e.querySelectorAll("br").forEach(r=>r.replaceWith(" ")),e.querySelectorAll(i).forEach(r=>r.append(" ")),e.querySelectorAll("pre").forEach(r=>r.replaceWith(" \u2026 "));let t=s(e.textContent??"");if(t.replace(/…/g,"").trim()===""&&(t=h),t.length<=c)return t;const n=t.slice(0,c),o=n.lastIndexOf(" ");return(o>c*.6?n.slice(0,o):n).replace(/[\s,.;:…]+$/,"")+"\u2026"}export{p as htmlExcerpt};
