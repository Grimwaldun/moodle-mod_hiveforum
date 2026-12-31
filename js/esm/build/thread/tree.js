/**
 * Build the reply tree from the flat list of posts returned by the server.
 *
 * @module     mod_hiveforum/thread/tree
 * @author     Grimwaldun <crymson.dev@gmail.com>
 * @copyright  2026 Hiveforum contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */function u(m,c=new Map){const n=[...m].sort((e,t)=>e.timecreated-t.timecreated||e.id-t.id),s=n.find(e=>e.isfirst)??null,d=new Map;for(const e of n)d.set(e.id,{post:e,children:[],descendants:0});const p=[];for(const e of n){if(s&&e.id===s.id)continue;const t=d.get(e.id),o=e.parentid&&e.parentid!==s?.id?d.get(e.parentid):void 0;o?o.children.push(t):p.push(t)}const l=e=>{const t=e.children.map(l),o=c.get(e.post.id);if(o&&o.post===e.post&&o.children.length===t.length&&t.every((r,i)=>r===o.children[i]))return o;const f={post:e.post,children:t,descendants:t.reduce((r,i)=>r+1+i.descendants,0)};return c.set(e.post.id,f),f};return{root:s,replies:p.map(l)}}export{u as buildTree};
