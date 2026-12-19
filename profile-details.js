const profileForm = document.querySelector("#profile-details-form");

if (profileForm) {
  const saveStatus = document.querySelector("#profile-save-status");
  const saveButton = profileForm.querySelector('button[type="submit"]');

  profileForm.addEventListener("submit", async (event) => {
    event.preventDefault();

    const fields = new FormData(profileForm);
    saveButton.disabled = true;
    saveStatus.textContent = "Сохраняем профиль…";

    try {
      const response = await fetch("api/profile.php", {
        method: "PUT",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({
          name: fields.get("name"),
          email: fields.get("email"),
          csrf: fields.get("csrf"),
        }),
      });
      const data = await response.json();

      if (!response.ok) {
        saveStatus.textContent = data.error || "Не удалось сохранить профиль.";
        return;
      }

      profileForm.elements.namedItem("name").value = data.profile.name;
      profileForm.elements.namedItem("email").value = data.profile.email;
      saveStatus.textContent = data.message;
    } catch {
      saveStatus.textContent = "Не удалось связаться с сервером.";
    } finally {
      saveButton.disabled = false;
    }
  });
}