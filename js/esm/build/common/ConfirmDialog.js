import{useEffect as b,useId as r,useRef as p}from"react";import{useStrings as h}from"@moodle/lms/mod_hiveforum/common/i18n";import{jsx as t,jsxs as c}from"react/jsx-runtime";/**
 * Accessible confirmation dialogue built on the native <dialog> element
 * (focus trap, Escape and backdrop handled by the browser).
 *
 * @module     mod_hiveforum/common/ConfirmDialog
 * @author     Grimwaldun <crymson.dev@gmail.com>
 * @copyright  2026 Hiveforum contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */function _({open:a,title:d,message:f,confirmLabel:g,danger:i=!1,onConfirm:m,onClose:e}){const u=h(),n=p(null),s=r(),l=r();return b(()=>{const o=n.current;o&&(a&&!o.open?o.showModal():!a&&o.open&&o.close())},[a]),t("dialog",{ref:n,className:"hf-dialog","aria-labelledby":s,"aria-describedby":l,onClose:e,onClick:o=>{o.target===n.current&&e()},children:c("div",{className:"hf-dialog__body",children:[t("h2",{id:s,className:"hf-dialog__title",children:d}),t("p",{id:l,className:"hf-dialog__message",children:f}),c("div",{className:"hf-dialog__actions",children:[t("button",{type:"button",className:"btn btn-secondary",onClick:e,autoFocus:i,children:u("cancel")}),t("button",{type:"button",className:`btn ${i?"btn-danger":"btn-primary"}`,onClick:()=>{m(),e()},autoFocus:!i,children:g})]})]})})}export{_ as default};
