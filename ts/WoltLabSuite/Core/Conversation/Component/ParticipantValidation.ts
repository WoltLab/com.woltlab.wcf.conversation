/**
 * Reports participants that cannot be added to a conversation right after they
 * have been selected, instead of only after the form has been submitted.
 *
 * The form submission still validates the participants, this is purely a hint.
 *
 * @author  Marcel Werk
 * @copyright  2001-2026 WoltLab GmbH
 * @license  GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 */

import { debounce } from "WoltLabSuite/Core/Core";
import { setFieldError } from "WoltLabSuite/Core/Form/Builder/Field/Error";
import { getValues } from "WoltLabSuite/Core/Ui/ItemList/User";
import { validateParticipants } from "../../Api/Conversations/ValidateParticipants";

export function setup(fieldId: string): void {
  const input = document.getElementById(fieldId);
  if (input === null) {
    return;
  }

  let lastUsernames = "";
  let requestCounter = 0;
  // Errors from a failed form submission must be removable as well.
  let hasError = document.getElementById(fieldId + "Container")?.classList.contains("formError") ?? false;

  // `Ui/ItemList` dispatches an `input` event on the visible input whenever an
  // item is added or removed. The event also fires while typing a search term,
  // which is filtered out by comparing the selected usernames.
  input.addEventListener(
    "input",
    debounce(async () => {
      const usernames = getValues(fieldId)
        .filter((item) => item.type !== "group")
        .map((item) => item.value);

      const key = usernames.join(",");
      if (key === lastUsernames) {
        return;
      }
      lastUsernames = key;

      const requestId = ++requestCounter;
      let errors: string[] = [];
      if (usernames.length > 0) {
        const response = await validateParticipants(usernames);
        if (!response.ok || requestId !== requestCounter) {
          return;
        }

        errors = response.value.map((error) => error.message);
      }

      if (errors.length > 0) {
        // The messages are already escaped by the server.
        setFieldError(fieldId, errors.join("<br>"), true);
        hasError = true;
      } else if (hasError) {
        setFieldError(fieldId, null);
        hasError = false;
      }
    }, 300),
  );
}
