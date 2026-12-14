// Anmälningsformuläret (på webbplatsen och under "Ny anmälan" i administrationen):
// - "Antal deltagare" kan inte bli fler än de lediga platserna på valt kurstillfälle.
// - När kursen kräver personnummer visas en rad med namn och personnummer per deltagare.
document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('.eka-form').forEach(function (form) {
    const count = form.querySelector('[name="participants"]');
    const session = form.querySelector('[name="session"]');
    const overbook = form.querySelector('[name="overbook"]');
    if (!count) return;
    const absoluteMax = parseInt(count.max, 10) || 20;

    let hint = form.querySelector('.eka-seats-hint');
    if (!hint) {
      hint = document.createElement('small');
      hint.className = 'eka-seats-hint';
      count.insertAdjacentElement('afterend', hint);
    }

    function seatsLeft() {
      // Ett enda tillfälle är ett dolt fält; annars en rullgardin.
      const option = session && (session.selectedOptions ? session.selectedOptions[0] : session);
      if (!option || !option.value || option.dataset.left === undefined) return null;
      return parseInt(option.dataset.left, 10) || 0;
    }

    function limit() {
      const left = seatsLeft();
      const free = overbook && overbook.checked;
      const max = left === null || free ? absoluteMax : Math.max(1, Math.min(absoluteMax, left));
      count.max = max;
      if ((parseInt(count.value, 10) || 1) > max) count.value = max;
      if (left === null) hint.textContent = '';
      else if (free) hint.textContent = left + ' platser kvar. Överbokning är tillåten.';
      else hint.textContent = left > 0 ? 'Högst ' + max + ' (' + left + ' platser kvar).' : 'Tillfället är fullbokat.';
      syncParticipants();
    }

    const list = form.querySelector('.eka-participants');
    const template = form.querySelector('.eka-participant-template');
    function syncParticipants() {
      if (!form.hasAttribute('data-pnr') || !list || !template) return;
      const wanted = Math.max(1, Math.min(parseInt(count.max, 10) || absoluteMax, parseInt(count.value, 10) || 1));
      while (list.children.length < wanted) {
        const i = list.children.length;
        list.insertAdjacentHTML('beforeend', template.innerHTML.split('__I__').join(i).split('__NR__').join(i + 1));
      }
      while (list.children.length > wanted) list.lastElementChild.remove();
    }

    count.addEventListener('input', syncParticipants);
    count.addEventListener('change', limit);
    if (session) session.addEventListener('change', limit);
    if (overbook) overbook.addEventListener('change', limit);
    limit();
  });
});
