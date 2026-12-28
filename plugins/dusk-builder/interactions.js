(() => {
  for (const trigger of document.querySelectorAll("button[data-dusk-open]")) {
    const dialog = document.getElementById(trigger.dataset.duskOpen);
    if (!(dialog instanceof HTMLDialogElement)) continue;
    const key = "dusk:" + location.pathname + ":" + dialog.dataset.once;
    let handled = false;
    function open(manual) {
      if (dialog.open || (!manual && handled)) return;
      handled = true;
      if (!manual && dialog.dataset.once) {
        try { if (sessionStorage.getItem(key)) return; } catch { return; }
      }
      if (!manual && document.querySelector("dialog[open]")) return;
      dialog.showModal();
      if (dialog.dataset.once) {
        try { sessionStorage.setItem(key, "1"); } catch { /* Optional frequency storage. */ }
      }
    }
    trigger.addEventListener("click", () => open(true));
    dialog.addEventListener("close", () => trigger.focus({ preventScroll: true }));
    if (dialog.dataset.trigger === "delay") setTimeout(() => open(false), 3000);
    if (dialog.dataset.trigger === "scroll") {
      const check = () => {
        if (scrollY > 0 && scrollY >= (document.documentElement.scrollHeight - innerHeight) / 2) {
          window.removeEventListener("scroll", check);
          open(false);
        }
      };
      window.addEventListener("scroll", check, { passive: true });
    }
  }
})();
