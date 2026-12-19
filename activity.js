const activityStatus = document.querySelector("#activity-status");
const activityList = document.querySelector("#activity-list");

const labels = {
  login: "Вход в аккаунт",
  logout: "Выход из аккаунта",
  profile_updated: "Профиль обновлён",
  password_changed: "Пароль изменён",
  feedback_sent: "Отправлено обращение или отзыв",
  review_published: "Опубликован отзыв на карточке",
  booking_confirmed: "Подтверждено бронирование",
};

async function loadActivity() {
  try {
    const response = await fetch("api/actions.php");
    const data = await response.json();

    if (!response.ok) {
      activityStatus.textContent = data.error || "Не удалось загрузить журнал.";
      return;
    }

    if (data.actions.length === 0) {
      activityStatus.textContent = "Действий пока нет.";
      return;
    }

    for (const entry of data.actions) {
      const row = document.createElement("li");
      row.textContent = `${labels[entry.action] ?? entry.action} · ${entry.created_at}`;
      activityList.append(row);
    }

    activityList.hidden = false;
    activityStatus.textContent = "";
  } catch {
    activityStatus.textContent = "Не удалось загрузить журнал.";
  }
}

if (activityStatus && activityList) {
  loadActivity();
}