var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
/**
 * Shared state and actions of the thread view.
 *
 * @module     mod_hiveforum/thread/context
 * @author     Grimwaldun <crymson.dev@gmail.com>
 * @copyright  2026 Hiveforum contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import { createContext, useContext, useSyncExternalStore } from "react";
const createUiStore = /* @__PURE__ */ __name(() => {
  let ui = { replyingTo: null, editing: null, highlighted: null };
  const listeners = /* @__PURE__ */ new Set();
  return {
    get: /* @__PURE__ */ __name(() => ui, "get"),
    set: /* @__PURE__ */ __name((change) => {
      ui = { ...ui, ...change };
      listeners.forEach((notify) => notify());
    }, "set"),
    subscribe: /* @__PURE__ */ __name((listener) => {
      listeners.add(listener);
      return () => {
        listeners.delete(listener);
      };
    }, "subscribe")
  };
}, "createUiStore");
const ThreadContext = createContext(null);
const useThread = /* @__PURE__ */ __name(() => {
  const value = useContext(ThreadContext);
  if (!value) {
    throw new Error("useThread() outside of <ThreadContext.Provider>");
  }
  return value;
}, "useThread");
const useThreadUi = /* @__PURE__ */ __name((select) => {
  const { ui } = useThread();
  return useSyncExternalStore(ui.subscribe, () => select(ui.get()));
}, "useThreadUi");
export {
  ThreadContext,
  createUiStore,
  useThread,
  useThreadUi
};
//# sourceMappingURL=context.dev.js.map
