const form = document.querySelector("#program-search");
const input = document.querySelector("#program-query");
const status = document.querySelector("#program-search-status");
const results = document.querySelector("#program-search-results");
const button = form.querySelector('button[type="submit"]');

form.addEventListener("submit", async (event) => {
  event.preventDefault();

  results.replaceChildren();
  results.hidden = true;

  const query = input.value.trim();

  if (query === "") {
    status.textContent = "Введи название или часть описания.";
    return;
  }

  status.textContent = "Ищем по программе…";
  button.disabled = true;

  try {
    const params = new URLSearchParams({ q: query });
    const response = await fetch(`api/search.php?${params}`);
    const data = await response.json();

    if (!response.ok) {
      status.textContent = data.error || "Поиск сейчас недоступен.";
      return;
    }

    if (data.results.length === 0) {
      status.textContent = `По запросу «${query}» ничего не найдено.`;
      return;
    }

    for (const item of data.results) {
      const row = document.createElement("li");
      const link = document.createElement("a");
      const description = document.createElement("p");

      link.className = "text-link";
      link.href = `item.php?alias=${encodeURIComponent(item.alias)}`;
      link.textContent = item.name;
      description.textContent = item.short_description;

      row.append(link, description);
      results.append(row);
    }

    status.textContent = `Найдено: ${data.results.length}`;
    results.hidden = false;
  } catch {
    status.textContent = "Не удалось получить результаты поиска.";
  } finally {
    button.disabled = false;
  }
});