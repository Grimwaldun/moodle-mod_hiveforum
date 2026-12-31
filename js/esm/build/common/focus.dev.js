var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
/**
 * Keep the keyboard focus where the user was when an element of the page disappears.
 *
 * @module     mod_hiveforum/common/focus
 * @author     Grimwaldun <crymson.dev@gmail.com>
 * @copyright  2026 Hiveforum contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import { useEffect, useRef } from "react";
const focusLost = /* @__PURE__ */ __name(() => !document.activeElement || document.activeElement === document.body, "focusLost");
function useReturnFocus(open, trigger) {
  const wasOpen = useRef(open);
  useEffect(() => {
    if (wasOpen.current && !open && focusLost()) {
      trigger.current?.focus();
    }
    wasOpen.current = open;
  }, [open, trigger]);
}
__name(useReturnFocus, "useReturnFocus");
export {
  focusLost,
  useReturnFocus
};
//# sourceMappingURL=focus.dev.js.map
