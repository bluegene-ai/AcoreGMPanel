(function () {
  'use strict';
  if (!document.body || document.body.dataset.module !== 'character_trajectory') {
    return;
  }

  function setAllDetails(open) {
    document.querySelectorAll('.traj-quest-col details').forEach(function (node) {
      node.open = open;
    });
  }

  document.querySelectorAll('[data-traj-expand-all]').forEach(function (button) {
    button.addEventListener('click', function () { setAllDetails(true); });
  });
  document.querySelectorAll('[data-traj-collapse-all]').forEach(function (button) {
    button.addEventListener('click', function () { setAllDetails(false); });
  });

  function openTarget(target) {
    if (!target) {
      return;
    }
    if (target.tagName === 'DETAILS') {
      target.open = true;
    }
    target.scrollIntoView({ behavior: 'smooth', block: 'start' });
    if (target.id) {
      try {
        history.replaceState(null, '', '#' + target.id);
      } catch (e) {
        location.hash = target.id;
      }
    }
  }

  document.querySelectorAll('[data-jump-target]').forEach(function (item) {
    item.addEventListener('click', function (ev) {
      var link = ev.target && ev.target.closest ? ev.target.closest('a') : null;
      if (link && !link.classList.contains('traj-jump-link')) {
        return;
      }
      var target = document.getElementById(item.getAttribute('data-jump-target') || '');
      if (!target) {
        return;
      }
      ev.preventDefault();
      openTarget(target);
    });
  });

  function openHashTarget() {
    if (!location.hash || location.hash.length < 2) {
      return;
    }
    var id = decodeURIComponent(location.hash.slice(1));
    var target = document.getElementById(id);
    if (target && target.tagName === 'DETAILS') {
      target.open = true;
    }
    if (target) {
      target.scrollIntoView({ block: 'start' });
    }
  }
  window.addEventListener('hashchange', openHashTarget);
  openHashTarget();
})();
