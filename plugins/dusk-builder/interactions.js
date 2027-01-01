(() => {
  for (const host of document.querySelectorAll(".db-lottie [data-db-solid]")) {
    const canvas = host.querySelector("canvas");
    const button = host.querySelector("button");
    if (!canvas || !button) continue;
    const ctx = canvas.getContext("2d");
    if (!ctx) continue;
    let doc;
    try {
      doc = JSON.parse(host.dataset.dbSolid);
    } catch {
      continue;
    }
    const duration = ((doc.op - doc.ip) * 1000) / doc.fr;
    let elapsed = 0,
      start = 0,
      handle = null;
    function sample(keys, frame) {
      let i = 0;
      while (i + 1 < keys.length && keys[i + 1][0] <= frame) i++;
      const [time, value, hold] = keys[i],
        next = keys[i + 1];
      if (!next || hold || frame <= time) return value;
      const progress = (frame - time) / (next[0] - time);
      return value.map((v, j) => v + progress * ((next[1][j] ?? v) - v));
    }
    function draw(ms) {
      ctx.clearRect(0, 0, canvas.width, canvas.height);
      const frame = doc.ip + (ms * doc.fr) / 1000;
      for (const layer of doc.layers) {
        if (frame < layer.ip || frame >= layer.op) continue;
        const [x, y] = sample(layer.p, frame),
          [ax, ay] = sample(layer.a, frame),
          [sx, sy] = sample(layer.s, frame);
        ctx.save();
        ctx.globalAlpha = Math.min(
          1,
          Math.max(0, sample(layer.o, frame)[0] / 100),
        );
        ctx.translate(x, y);
        ctx.rotate((sample(layer.r, frame)[0] * Math.PI) / 180);
        ctx.scale(sx / 100, sy / 100);
        ctx.fillStyle = layer.sc;
        ctx.fillRect(-ax, -ay, layer.sw, layer.sh);
        ctx.restore();
      }
    }
    function pause() {
      if (handle !== null) cancelAnimationFrame(handle);
      handle = null;
      button.textContent = button.dataset.play;
    }
    function tick(now) {
      elapsed = Math.max(0, now - start);
      if (elapsed >= duration || !host.isConnected) {
        pause();
        elapsed = 0;
        draw(0);
        return;
      }
      draw(elapsed);
      handle = requestAnimationFrame(tick);
    }
    button.addEventListener("click", () => {
      if (handle !== null) {
        pause();
        return;
      }
      button.textContent = button.dataset.pause;
      start = performance.now() - elapsed;
      handle = requestAnimationFrame(tick);
    });
    document.addEventListener("visibilitychange", () => {
      if (document.hidden) pause();
    });
    draw(0);
    pause();
    button.hidden = false;
  }
  for (const button of document.querySelectorAll("button[data-db-embed]")) {
    const url = new URL(button.dataset.dbEmbed, document.baseURI);
    if (!(
      (url.origin === "https://www.google.com" &&
        url.pathname === "/maps/embed") ||
      (url.origin === "https://www.facebook.com" &&
        /^\/plugins\/(page|post|video)\.php$/.test(url.pathname))
    ))
      continue;
    const [open, close] = button.children;
    let frame;
    button.addEventListener("click", () => {
      if (frame) {
        frame.remove();
        frame = null;
      } else {
        frame = document.createElement("iframe");
        frame.title =
          button.nextElementSibling.textContent.trim() || open.textContent;
        frame.referrerPolicy = "no-referrer";
        frame.width = "100%";
        frame.height = "450";
        frame.setAttribute(
          "sandbox",
          "allow-scripts allow-same-origin allow-popups",
        );
        frame.src = url.href;
        button.parentElement.append(frame);
      }
      open.hidden = !!frame;
      close.hidden = !frame;
      button.setAttribute("aria-expanded", String(!!frame));
    });
  }
  for (const toolbar of document.querySelectorAll("[data-db-portfolio]")) {
    const cards = [...toolbar.nextElementSibling.children];
    if (!cards.length) continue;
    const filter = toolbar.querySelector("select");
    const [prev, next] = toolbar.querySelectorAll("button");
    const output = toolbar.querySelector("output");
    let position = 0;
    function draw(delta) {
      const shown = cards.filter(
        (el) =>
          !filter?.value ||
          el.dataset.dbCategories.split(" ").includes(filter.value),
      );
      position =
        delta && shown.length
          ? (position + delta + shown.length) % shown.length
          : 0;
      const visible = new Set(
        prev ? shown.slice(position, position + 1) : shown,
      );
      for (const card of cards) card.hidden = !visible.has(card);
      if (prev) prev.disabled = next.disabled = shown.length < 2;
      output.textContent =
        prev && shown.length
          ? position +
            1 +
            " / " +
            shown.length +
            " · " +
            shown[position].querySelector("h3").textContent
          : String(shown.length);
    }
    filter?.addEventListener("change", () => draw(0));
    prev?.addEventListener("click", () => draw(-1));
    next?.addEventListener("click", () => draw(1));
    draw(0);
    toolbar.hidden = false;
  }
  for (const trigger of document.querySelectorAll("button[data-dusk-open]")) {
    const dialog = document.getElementById(trigger.dataset.duskOpen);
    if (!(dialog instanceof HTMLDialogElement)) continue;
    const key = "dusk:" + location.pathname + ":" + dialog.dataset.once;
    let handled = false;
    function open(manual) {
      if (dialog.open || (!manual && handled)) return;
      handled = true;
      if (!manual && dialog.dataset.once) {
        try {
          if (sessionStorage.getItem(key)) return;
        } catch {
          return;
        }
      }
      if (!manual && document.querySelector("dialog[open]")) return;
      dialog.showModal();
      if (dialog.dataset.once) {
        try {
          sessionStorage.setItem(key, "1");
        } catch {
          /* Optional frequency storage. */
        }
      }
    }
    trigger.addEventListener("click", () => open(true));
    dialog.addEventListener("close", () =>
      trigger.focus({ preventScroll: true }),
    );
    if (dialog.dataset.trigger === "delay") setTimeout(() => open(false), 3000);
    if (dialog.dataset.trigger === "exit") {
      const leave = (event) => {
        if (
          event.pointerType !== "mouse" ||
          event.clientY > 0 ||
          event.relatedTarget
        )
          return;
        document.documentElement.removeEventListener("pointerleave", leave);
        open(false);
      };
      document.documentElement.addEventListener("pointerleave", leave);
    }
    if (dialog.dataset.trigger === "scroll") {
      const check = () => {
        if (
          scrollY > 0 &&
          scrollY >= (document.documentElement.scrollHeight - innerHeight) / 2
        ) {
          window.removeEventListener("scroll", check);
          open(false);
        }
      };
      window.addEventListener("scroll", check, { passive: true });
    }
  }
})();
(() => {
  const reduced = matchMedia("(prefers-reduced-motion: reduce)");
  for (const form of document.querySelectorAll("form.db-contact")) {
    const rules = [...form.querySelectorAll("[data-db-when]")].map((el) => [
      el.querySelector("input,textarea,select"),
      JSON.parse(el.dataset.dbWhen),
    ]);
    const sync = () => {
      for (const [input, rule] of rules) {
        const source = form.elements.namedItem("answer_" + rule.source);
        const value =
          source?.type === "checkbox" && !source.checked
            ? ""
            : source?.value.trim();
        const active =
          !!source &&
          !source.disabled &&
          {
            filled: !!value,
            empty: !value,
            equals: value === rule.value.trim(),
            differs: value !== rule.value.trim(),
          }[rule.op];
        input.disabled = !active;
        if (input.hasAttribute("data-db-required")) input.required = active;
        if (!nav) input.closest("label").hidden = !active;
      }
    };
    const nav = form.querySelector("[data-db-steps]");
    if (nav) {
      const fields = [
        ...form.querySelectorAll(
          "label:not([hidden]) > :is(input,textarea,select)",
        ),
      ];
      const [back, next] = nav.querySelectorAll("button");
      const send = form.querySelector("[type=submit]");
      const status = nav.querySelector("output");
      const error = document.createElement("p");
      error.id = "db-error-" + Array.from(document.forms).indexOf(form);
      error.role = "alert";
      nav.before(error);
      let current = fields[0];
      function clear() {
        error.textContent = "";
        current.removeAttribute("aria-invalid");
        current.removeAttribute("aria-describedby");
      }
      function show(field, focus = true) {
        clear();
        current = field;
        for (const item of fields)
          item.closest("label").hidden = item !== current;
        back.disabled = current === fields[0];
        send.hidden = current !== fields.at(-1);
        next.hidden = !send.hidden;
        const path = fields.filter((item) => !item.disabled);
        status.textContent = path.indexOf(current) + 1 + " / " + path.length;
        if (focus) current.focus();
      }
      function advance(event) {
        sync();
        const invalid = fields.find(
          (item) =>
            !item.disabled &&
            !item.validity.valid &&
            fields.indexOf(item) <= fields.indexOf(current),
        );
        if (invalid) {
          event.preventDefault();
          show(invalid);
          current.setAttribute("aria-invalid", "true");
          current.setAttribute("aria-describedby", error.id);
          error.textContent = current.validationMessage;
        } else if (current !== fields.at(-1)) {
          event.preventDefault();
          show(
            fields
              .slice(fields.indexOf(current) + 1)
              .find((item) => !item.disabled),
          );
        }
      }
      back.onclick = () =>
        show(
          fields
            .slice(0, fields.indexOf(current))
            .reverse()
            .find((item) => !item.disabled),
        );
      next.onclick = advance;
      form.addEventListener("submit", advance);
      form.addEventListener("input", clear);
      form.addEventListener("reset", () =>
        setTimeout(() => show(fields[0]), 0),
      );
      form.noValidate = true;
      nav.hidden = false;
      sync();
      show(current, false);
    }
    form.addEventListener("input", sync);
    form.addEventListener("change", sync);
    form.addEventListener("reset", () => setTimeout(sync, 0));
    sync();
  }
  for (const bar of document.querySelectorAll(
    "[data-db-tabs],[data-db-slides]",
  )) {
    const panels = [...bar.nextElementSibling.children],
      buttons = [...bar.querySelectorAll("button")];
    const tabs = bar.hasAttribute("data-db-tabs");
    let active = 0;
    function show(n) {
      active = (n + panels.length) % panels.length;
      panels.forEach((p, i) => {
        if (i !== active && !p.hidden && bar.hasAttribute("data-db-playlist"))
          p.querySelector("video")?.pause();
        p.hidden = i !== active;
        if (tabs) {
          buttons[i].setAttribute("aria-selected", String(!p.hidden));
          buttons[i].tabIndex = p.hidden ? -1 : 0;
        }
      });
      if (!tabs)
        bar.querySelector("output").textContent =
          active + 1 + " / " + panels.length;
    }
    if (bar.hasAttribute("data-db-playlist")) {
      panels.forEach((panel, index) => {
        const video = panel.querySelector("video");
        video.setAttribute("aria-labelledby", buttons[index].id);
        video.addEventListener("ended", () => {
          if (index !== active || !panels[index + 1]) return;
          const focused =
            panel.contains(document.activeElement) ||
            document.activeElement === buttons[index];
          show(index + 1);
          if (focused) buttons[active].focus({ preventScroll: true });
          panels[active]
            .querySelector("video")
            .play()
            .catch(() => {});
        });
      });
    }
    if (tabs) bar.setAttribute("role", "tablist");
    buttons.forEach((button, i) => {
      if (tabs) {
        button.setAttribute("role", "tab");
        panels[i].setAttribute("role", "tabpanel");
        panels[i].setAttribute("aria-labelledby", button.id);
        panels[i].tabIndex = 0;
        button.addEventListener("keydown", (event) => {
          const dir = getComputedStyle(bar).direction === "rtl" ? -1 : 1;
          const target = {
            Home: 0,
            End: panels.length - 1,
            ArrowRight: i + dir,
            ArrowLeft: i - dir,
          }[event.key];
          if (target !== undefined) {
            event.preventDefault();
            show(target);
            buttons[active].focus();
          }
        });
      }
      button.addEventListener("click", () =>
        show(tabs ? i : active + (i ? 1 : -1)),
      );
    });
    show(0);
    bar.hidden = false;
  }
  if ("IntersectionObserver" in window) {
    const observer = new IntersectionObserver((entries) => {
      for (const { target, isIntersecting } of entries) {
        if (!isIntersecting) continue;
        observer.unobserve(target);
        if (reduced.matches) continue;
        if (target.hasAttribute("data-db-count")) {
          const end = Number(target.textContent),
            start = performance.now();
          function tick(now) {
            const t = Math.max(0, Math.min(1, (now - start) / 900));
            target.textContent = String(Math.round(end * (1 - (1 - t) ** 3)));
            if (t < 1) requestAnimationFrame(tick);
          }
          requestAnimationFrame(tick);
        } else target.classList.add("db-seen");
      }
    });
    document
      .querySelectorAll(".db-reveal,[data-db-count]")
      .forEach((el) => observer.observe(el));
  }
  const timers = new Set(document.querySelectorAll("[data-db-until]"));
  function refresh() {
    for (const time of timers) {
      const seconds = Math.max(
        0,
        Number(time.dataset.dbUntil) - Math.floor(Date.now() / 1000),
      );
      time.textContent = [
        Math.floor(seconds / 3600),
        Math.floor(seconds / 60) % 60,
        seconds % 60,
      ]
        .map((n) => String(n).padStart(2, "0"))
        .join(":");
      if (!seconds) timers.delete(time);
    }
    if (timers.size) setTimeout(refresh, 1000);
  }
  refresh();
})();
(() => {
  const meters = document.querySelectorAll("[data-db-reading]");
  if (!meters.length) return;
  let pending = false;
  const update = () => {
    if (pending) return;
    pending = true;
    requestAnimationFrame(() => {
      const max = document.documentElement.scrollHeight - innerHeight;
      const value =
        max <= 0
          ? 100
          : Math.max(0, Math.min(100, Math.round((scrollY / max) * 100)));
      for (const meter of meters) meter.value = value;
      pending = false;
    });
  };
  addEventListener("scroll", update, { passive: true });
  addEventListener("resize", update);
  if ("ResizeObserver" in window)
    new ResizeObserver(update).observe(document.body);
  update();
})();
