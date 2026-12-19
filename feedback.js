const feedbackForm = document.querySelector("#feedback-form");

if (feedbackForm) {
  const feedbackUrl = feedbackForm.getAttribute("action");
  const title = document.querySelector("#feedback-list-title");
  const list = document.querySelector("#feedback-list");
  const listStatus = document.querySelector("#feedback-list-status");
  const formStatus = document.querySelector("#feedback-status");
  const button = feedbackForm.querySelector('button[type="submit"]');

  async function loadFeedback() {
    try {
      const response = await fetch(feedbackUrl);
      const data = await response.json();

      if (!response.ok) {
        listStatus.textContent = data.error || "Не удалось загрузить список.";
        return;
      }

      title.textContent = data.isAdmin
        ? "Все отзывы и обращения"
        : "Мои отзывы и обращения";

      list.replaceChildren();

      for (const entry of data.entries) {
        const row = document.createElement("li");
        const subject = document.createElement("h3");
        const message = document.createElement("p");
        const details = document.createElement("small");

        subject.textContent = entry.subject;
        message.textContent = entry.message;
        message.style.whiteSpace = "pre-wrap";

        const parts = [];
        if (data.isAdmin) parts.push(`Автор: ${entry.author}`);
        if (entry.rating !== null) parts.push(`Оценка: ${entry.rating} из 5`);
        parts.push(entry.created_at);
        details.textContent = parts.join(" · ");

        row.append(subject, message, details);
        list.append(row);
      }

      list.hidden = data.entries.length === 0;
      listStatus.textContent = list.hidden ? "Сообщений пока нет." : "";
    } catch {
      listStatus.textContent = "Не удалось загрузить список.";
    }
  }

  feedbackForm.addEventListener("submit", async (event) => {
    event.preventDefault();

    button.disabled = true;
    formStatus.textContent = "Отправляем сообщение…";

    try {
      const response = await fetch(feedbackUrl, {
        method: "POST",
        body: new FormData(feedbackForm),
      });
      const data = await response.json();

      if (!response.ok) {
        formStatus.textContent = data.error || "Не удалось отправить сообщение.";
        return;
      }

      feedbackForm.reset();
      formStatus.textContent = data.message;
      await loadFeedback();
    } catch {
      formStatus.textContent = "Не удалось связаться с сервером.";
    } finally {
      button.disabled = false;
    }
  });

  loadFeedback();
}