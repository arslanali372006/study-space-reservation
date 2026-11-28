/* StudySpace - Assignment 2.
   The browser talks to api.php with fetch() and async/await. All data lives in the
   server's database; the only thing kept in localStorage is the room-type filter
   preference (not sensitive). */

"use strict";

const API = "api.php";
const PREF_KEY = "studySpaceTypeFilter";

let rooms = [];
let reservations = [];
let csrfToken = "";

const roomList = document.getElementById("room-list");
const roomSelect = document.getElementById("room-select");
const bookingForm = document.getElementById("booking-form");
const formMessage = document.getElementById("form-message");
const reservationList = document.getElementById("reservation-list");
const availabilityNote = document.getElementById("availability-note");
const typeFilter = document.getElementById("type-filter");

/* ---------- fetch helper ---------- */

async function api(resource, { method = "GET", params = {}, body } = {}) {
  const query = new URLSearchParams({ resource, ...params });
  const headers = { Accept: "application/json" };
  if (method !== "GET") headers["X-CSRF-Token"] = csrfToken;
  if (body) headers["Content-Type"] = "application/json";

  let response;
  try {
    response = await fetch(`${API}?${query}`, {
      method,
      headers,
      credentials: "same-origin",
      body: body ? JSON.stringify(body) : undefined
    });
  } catch (networkError) {
    throw new Error("Could not reach the server. Check your connection and try again.");
  }

  let payload;
  try {
    payload = await response.json();
  } catch (parseError) {
    throw new Error("The server sent an unexpected response.");
  }
  if (!response.ok || !payload.ok) throw new Error(payload.error || "Request failed.");
  return payload.data;
}

/* ---------- small DOM helpers (textContent only, so user text is never read as HTML) ---------- */

function el(tag, className, text) {
  const node = document.createElement(tag);
  if (className) node.className = className;
  if (text !== undefined) node.textContent = text;
  return node;
}

function stateBox(container, kind, message, retry) {
  container.replaceChildren();
  const box = el("p", `state-box ${kind}`, message);
  if (retry) {
    const button = el("button", "small-button", "Try again");
    button.type = "button";
    button.addEventListener("click", retry);
    box.append(" ", button);
  }
  container.appendChild(box);
}

function showMessage(message, type) {
  formMessage.textContent = message;
  formMessage.className = `form-message ${type || ""}`;
}

function today() {
  const d = new Date();
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, "0")}-${String(d.getDate()).padStart(2, "0")}`;
}

function roomById(id) {
  return rooms.find(room => room.id === Number(id));
}

/* ---------- rooms ---------- */

async function loadRooms() {
  stateBox(roomList, "loading", "Loading study spaces...");
  try {
    rooms = await api("rooms");
    renderRoomOptions();
    renderRooms();
    updateStats();
  } catch (error) {
    stateBox(roomList, "error", error.message, loadRooms);
  }
}

function renderRoomOptions() {
  roomSelect.replaceChildren(new Option("Select a room", ""));
  rooms.forEach(room => roomSelect.add(new Option(`${room.name} · Capacity ${room.capacity}`, room.id)));
}

function renderRooms() {
  const minCapacity = Number(document.getElementById("capacity-filter").value);
  const type = typeFilter.value;
  const search = document.getElementById("room-search").value.trim().toLowerCase();

  const filtered = rooms.filter(room =>
    room.capacity >= minCapacity &&
    (type === "all" || room.type === type) &&
    room.name.toLowerCase().includes(search)
  );

  if (filtered.length === 0) {
    stateBox(roomList, "empty", "No study spaces match your filters. Try changing your search.");
    return;
  }

  roomList.replaceChildren();
  filtered.forEach(room => {
    const card = el("article", "room-card");
    const visual = el("div", "room-visual", room.icon);
    visual.setAttribute("aria-hidden", "true");

    const info = el("div", "room-info");
    const top = el("div", "room-top");
    top.append(el("h3", "", room.name), el("span", "tag", room.type));

    const meta = el("div", "room-meta");
    meta.append(
      el("span", "", `♧ ${room.capacity} ${room.capacity === 1 ? "person" : "people"}`),
      el("span", "", `◷ ${room.open_time}–${room.close_time}`),
      el("span", "", `Max ${room.max_duration_mins / 60}h`)
    );

    const link = el("a", "text-link", "Reserve this space →");
    link.href = "#booking";
    link.addEventListener("click", () => {
      roomSelect.value = room.id;
      loadAvailability();
    });

    info.append(top, meta, link);
    card.append(visual, info);
    roomList.appendChild(card);
  });
}

function updateStats() {
  document.getElementById("room-count").textContent = rooms.length;
  document.getElementById("available-count").textContent = rooms.filter(r => r.booked_today === 0).length;
  document.getElementById("reservation-count").textContent =
    reservations.filter(r => r.status === "booked" || r.status === "checked-in").length;
}

/* ---------- availability (busy slots for the chosen room + date) ---------- */

async function loadAvailability() {
  const roomId = roomSelect.value;
  const date = document.getElementById("booking-date").value;
  if (!roomId || !date) {
    availabilityNote.textContent = "";
    return;
  }
  availabilityNote.textContent = "Checking availability...";
  try {
    const busy = await api("availability", { params: { room_id: roomId, date } });
    availabilityNote.textContent = busy.length === 0
      ? "This room is free all day on that date."
      : "Already booked: " + busy.map(slot => `${slot.start_time}–${slot.end_time}`).join(", ");
  } catch (error) {
    availabilityNote.textContent = error.message;
  }
}

/* ---------- reservations ---------- */

async function loadReservations() {
  stateBox(reservationList, "loading", "Loading your reservations...");
  try {
    reservations = await api("reservations");
    renderReservations();
  } catch (error) {
    stateBox(reservationList, "error", error.message, loadReservations);
  }
}

function actionButton(label, className, handler) {
  const button = el("button", `small-button ${className}`.trim(), label);
  button.type = "button";
  button.addEventListener("click", handler);
  return button;
}

function renderReservations() {
  document.getElementById("my-reservation-count").textContent =
    `${reservations.length} ${reservations.length === 1 ? "reservation" : "reservations"}`;
  updateStats();

  if (reservations.length === 0) {
    stateBox(reservationList, "empty", "You do not have any reservations yet. Book a study space above.");
    return;
  }

  reservationList.replaceChildren();
  reservations.forEach(reservation => {
    const room = roomById(reservation.room_id);
    const card = el("article", "reservation-card");

    const details = el("div");
    details.append(
      el("h3", "", room ? room.name : "Unknown room"),
      el("p", "reservation-detail",
        `${reservation.student_name} · ${reservation.date} · ${reservation.start_time}–${reservation.end_time} · ${reservation.attendees} attendee(s)`),
      el("span", `status ${reservation.status}`, reservation.status)
    );

    const actions = el("div", "reservation-actions");
    if (reservation.status === "booked") {
      actions.append(
        actionButton("Check in", "", () => changeReservation(reservation.id, "check_in")),
        actionButton("Cancel", "danger", () => changeReservation(reservation.id, "cancel"))
      );
    } else if (reservation.status === "cancelled" || reservation.status === "no-show") {
      actions.append(actionButton("Remove", "danger", () => removeReservation(reservation.id)));
    }

    card.append(details, actions);
    reservationList.appendChild(card);
  });
}

async function changeReservation(id, action) {
  if (action === "cancel" && !confirm("Are you sure you want to cancel this reservation?")) return;
  try {
    await api("reservations", { method: "PATCH", params: { id }, body: { action } });
    showMessage(action === "cancel" ? "Reservation cancelled." : "You are checked in. Enjoy your session!", "success");
  } catch (error) {
    showMessage(error.message, "error");
  }
  await Promise.all([loadReservations(), loadRooms()]);
}

async function removeReservation(id) {
  try {
    await api("reservations", { method: "DELETE", params: { id } });
    showMessage("Reservation removed.", "success");
  } catch (error) {
    showMessage(error.message, "error");
  }
  await loadReservations();
}

/* ---------- booking form ---------- */

bookingForm.addEventListener("submit", async event => {
  event.preventDefault();
  const submit = bookingForm.querySelector("button[type=submit]");

  const data = {
    student_name: document.getElementById("student-name").value.trim(),
    room_id: Number(roomSelect.value),
    date: document.getElementById("booking-date").value,
    start_time: document.getElementById("start-time").value,
    end_time: document.getElementById("end-time").value,
    attendees: Number(document.getElementById("attendees").value)
  };

  submit.disabled = true;
  showMessage("Saving your reservation...", "");
  try {
    await api("reservations", { method: "POST", body: data });
    bookingForm.reset();
    document.getElementById("attendees").value = 1;
    availabilityNote.textContent = "";
    showMessage("Your study space has been reserved successfully.", "success");
    await Promise.all([loadReservations(), loadRooms()]);
  } catch (error) {
    showMessage(error.message, "error");   // server rules: conflict, hours, capacity...
    loadAvailability();
  } finally {
    submit.disabled = false;
  }
});

/* ---------- events + start-up ---------- */

document.getElementById("capacity-filter").addEventListener("change", renderRooms);
document.getElementById("room-search").addEventListener("input", renderRooms);
typeFilter.addEventListener("change", () => {
  try { localStorage.setItem(PREF_KEY, typeFilter.value); } catch (e) { /* storage blocked: ignore */ }
  renderRooms();
});
roomSelect.addEventListener("change", loadAvailability);
document.getElementById("booking-date").addEventListener("change", loadAvailability);

async function initialiseApp() {
  document.getElementById("booking-date").min = today();
  try {
    const saved = localStorage.getItem(PREF_KEY);
    if (saved && [...typeFilter.options].some(option => option.value === saved)) typeFilter.value = saved;
  } catch (e) { /* storage blocked: ignore */ }

  try {
    csrfToken = (await api("session")).csrf;
  } catch (error) {
    stateBox(roomList, "error", error.message, initialiseApp);
    return;
  }
  await Promise.all([loadRooms(), loadReservations()]);
}

initialiseApp();
