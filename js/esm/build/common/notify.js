import{requireAsync as n}from"@moodle/lms/core/amd";/**
 * Feedback through Moodle's own toasts and exception dialogue (AMD modules), so the
 * plugin looks and behaves like the rest of the site.
 *
 * @module     mod_hiveforum/common/notify
 * @author     Grimwaldun <crymson.dev@gmail.com>
 * @copyright  2026 Hiveforum contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */const d=(e,t="success")=>{n("core/toast").then(o=>o.add(e,{type:t})).catch(()=>{})},r=e=>{n("core/notification").then(t=>t.exception(e)).catch(()=>window.console.error(e))},s=["errortoomanyposts","errormessagetoolong","errormessagenesting","errormessageunreadable","errormessageempty"],i=e=>{const{errorcode:t,message:o}=e??{};return t&&s.includes(t)?o??"":""},a=e=>{i(e)||r(e)},l=e=>{e&&n("core_filters/events").then(t=>t.notifyFilterContentUpdated([e])).catch(()=>{})};export{r as exception,i as expectedMessage,l as filterContentUpdated,d as toast,a as unexpected};
