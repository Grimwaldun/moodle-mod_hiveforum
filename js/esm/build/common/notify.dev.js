var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
/**
 * Feedback through Moodle's own toasts and exception dialogue (AMD modules), so the
 * plugin looks and behaves like the rest of the site.
 *
 * @module     mod_hiveforum/common/notify
 * @author     Grimwaldun <crymson.dev@gmail.com>
 * @copyright  2026 Hiveforum contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import { requireAsync } from "@moodle/lms/core/amd";
const toast = /* @__PURE__ */ __name((message, type = "success") => {
  requireAsync("core/toast").then((module) => module.add(message, { type })).catch(() => void 0);
}, "toast");
const exception = /* @__PURE__ */ __name((error) => {
  requireAsync("core/notification").then((module) => module.exception(error)).catch(() => window.console.error(error));
}, "exception");
const EXPECTED_ERRORS = [
  "errortoomanyposts",
  "errormessagetoolong",
  "errormessagenesting",
  "errormessageunreadable",
  "errormessageempty"
];
const expectedMessage = /* @__PURE__ */ __name((error) => {
  const { errorcode, message } = error ?? {};
  return errorcode && EXPECTED_ERRORS.includes(errorcode) ? message ?? "" : "";
}, "expectedMessage");
const unexpected = /* @__PURE__ */ __name((error) => {
  if (!expectedMessage(error)) {
    exception(error);
  }
}, "unexpected");
const filterContentUpdated = /* @__PURE__ */ __name((node) => {
  if (!node) {
    return;
  }
  requireAsync("core_filters/events").then((module) => module.notifyFilterContentUpdated([node])).catch(() => void 0);
}, "filterContentUpdated");
export {
  exception,
  expectedMessage,
  filterContentUpdated,
  toast,
  unexpected
};
//# sourceMappingURL=notify.dev.js.map
