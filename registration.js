const form = document.querySelector("#registration-form");
const nameInput = document.querySelector("#name");
const attendance = document.querySelector("#attendance");
const errorMessage = document.querySelector("#registration-error");
const confirmation = document.querySelector("#confirmation");
const confirmationDetails = document.querySelector("#confirmation-details");
const submitButton = form.querySelector('button[type="submit"]');

form.addEventListener("submit", async (event) => {
  event.preventDefault();

  errorMessage.hidden = true;
  submitButton.disabled = true;

  const name = nameInput.value.trim();
  const days = attendance.selectedOptions[0].textContent.trim();

  try {
    const response = await fetch("event-registration.php", {
      method: "POST",
      body: new FormData(form),
    });
    const result = await response.json();

    if (!response.ok) {
      errorMessage.textContent = result.message;
      errorMessage.hidden = false;
      return;
    }

    confirmationDetails.textContent = `${name}, ты выбрал(а): ${days}.`;
    form.reset();
    form.hidden = true;
    confirmation.hidden = false;
    confirmation.querySelector("h3").focus();
  } catch {
    errorMessage.textContent = "Не удалось связаться с сервером. Проверь, что Apache запущен.";
    errorMessage.hidden = false;
  } finally {
    submitButton.disabled = false;
  }
});

document.querySelector("#new-registration").addEventListener("click", () => {
  confirmationDetails.textContent = "";
  confirmation.hidden = true;
  form.hidden = false;
  nameInput.focus();
});

form.hidden = false;