const slider = document.querySelector("#conference-slider");
const slides = Array.from(slider.querySelectorAll("[data-slide]"));
const controls = slider.querySelector("[data-slider-controls]");
const status = slider.querySelector("[data-slide-status]");

let current = 0;

function showSlide(index) {
  current = (index + slides.length) % slides.length;

  slides.forEach((slide, position) => {
    slide.hidden = position !== current;
  });

  status.textContent = `Слайд ${current + 1} из ${slides.length}`;
}

slider.querySelector("[data-prev]").addEventListener("click", () => {
  showSlide(current - 1);
});

slider.querySelector("[data-next]").addEventListener("click", () => {
  showSlide(current + 1);
});

showSlide(0);
controls.hidden = false;