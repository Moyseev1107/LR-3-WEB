const accountStatus = document.querySelector("#auth-api-status");

for (const form of document.querySelectorAll("form[data-auth-operation]")) {
  form.addEventListener("submit", async (event) => {
    event.preventDefault();

    const operation = form.dataset.authOperation;
    const button = form.querySelector('button[type="submit"]');
    const fields = new FormData(form);

    button.disabled = true;
    accountStatus.textContent = "Обрабатываем запрос…";

    try {
      const params = new URLSearchParams({ operation });
      const response = await fetch(`api/auth.php?${params}`, {
        method: "POST",
        body: fields,
      });

      if (!response.headers.get("content-type")?.includes("application/json")) {
        accountStatus.textContent = `API вернул неожиданный ответ (${response.status}).`;
        return;
      }

      const data = await response.json();

      if (!response.ok) {
        accountStatus.textContent = data.error || "Не удалось выполнить действие.";
        return;
      }

      window.location.assign("auth.php");
    } catch {
      accountStatus.textContent = "Не удалось связаться с сервером.";
    } finally {
      button.disabled = false;
    }
  });
}