(() => {
  const menu = document.querySelector("[data-mega-menu]");
  if (!menu) return;

  const trigger = menu.querySelector("[data-mega-trigger]");
  const panel = menu.querySelector("[data-mega-panel]");
  const tabs = [...menu.querySelectorAll("[data-mega-tab]")];
  const sections = [...menu.querySelectorAll("[data-mega-content]")];

  const setOpen = (open) => {
    panel.hidden = !open;
    trigger.setAttribute("aria-expanded", String(open));
  };

  const activate = (tab, focus = false) => {
    tabs.forEach((item) => {
      const active = item === tab;
      item.setAttribute("aria-selected", String(active));
      item.tabIndex = active ? 0 : -1;
    });

    sections.forEach((section) => {
      section.hidden = section.dataset.megaContent !== tab.dataset.megaTab;
    });

    if (focus) tab.focus();
  };

  trigger.addEventListener("click", () => setOpen(panel.hidden));

  tabs.forEach((tab, index) => {
    tab.addEventListener("mouseenter", () => activate(tab));
    tab.addEventListener("click", () => activate(tab));

    tab.addEventListener("keydown", (event) => {
      if (!["ArrowDown", "ArrowUp", "Home", "End"].includes(event.key)) return;

      event.preventDefault();

      const next =
        event.key === "Home"
          ? 0
          : event.key === "End"
            ? tabs.length - 1
            : (index + (event.key === "ArrowDown" ? 1 : -1) + tabs.length) %
              tabs.length;

      activate(tabs[next], true);
    });
  });

  document.addEventListener("click", (event) => {
    if (!menu.contains(event.target)) setOpen(false);
  });

  document.addEventListener("keydown", (event) => {
    if (event.key === "Escape" && !panel.hidden) {
      setOpen(false);
      trigger.focus();
    }
  });
})();
