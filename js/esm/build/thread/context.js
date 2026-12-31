import{createContext as o,useContext as n,useSyncExternalStore as s}from"react";/**
 * Shared state and actions of the thread view.
 *
 * @module     mod_hiveforum/thread/context
 * @author     Grimwaldun <crymson.dev@gmail.com>
 * @copyright  2026 Hiveforum contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */const a=()=>{let e={replyingTo:null,editing:null,highlighted:null};const t=new Set;return{get:()=>e,set:r=>{e={...e,...r},t.forEach(i=>i())},subscribe:r=>(t.add(r),()=>{t.delete(r)})}},d=o(null),l=()=>{const e=n(d);if(!e)throw new Error("useThread() outside of <ThreadContext.Provider>");return e},c=e=>{const{ui:t}=l();return s(t.subscribe,()=>e(t.get()))};export{d as ThreadContext,a as createUiStore,l as useThread,c as useThreadUi};
