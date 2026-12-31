import{useEffect as o,useRef as n}from"react";/**
 * Keep the keyboard focus where the user was when an element of the page disappears.
 *
 * @module     mod_hiveforum/common/focus
 * @author     Grimwaldun <crymson.dev@gmail.com>
 * @copyright  2026 Hiveforum contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */const u=()=>!document.activeElement||document.activeElement===document.body;function s(e,t){const c=n(e);o(()=>{c.current&&!e&&u()&&t.current?.focus(),c.current=e},[e,t])}export{u as focusLost,s as useReturnFocus};
