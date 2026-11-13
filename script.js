/* StudySpace - vanilla JavaScript client-side application.
   Data is stored in this browser using localStorage. No backend is used. */

"use strict";

const rooms = [
  { id: 1, name: "Focus Pod 01", type: "Individual", capacity: 1, openTime: "08:00", closeTime: "22:00", maxDurationMins: 180, icon: "◉" },
  { id: 2, name: "Reading Room", type: "Quiet", capacity: 2, openTime: "08:00", closeTime: "21:00", maxDurationMins: 240, icon: "▤" },
  { id: 3, name: "Collaboration Hub", type: "Group", capacity: 6, openTime: "09:00", closeTime: "22:00", maxDurationMins: 180, icon: "▥" },
  { id: 4, name: "Discussion Room A", type: "Group", capacity: 4, openTime: "08:00", closeTime: "20:00", maxDurationMins: 120, icon: "▦" },
  { id: 5, name: "Silent Study 02", type: "Quiet", capacity: 1, openTime: "07:00", closeTime: "23:00", maxDurationMins: 240, icon: "◫" },
  { id: 6, name: "Project Room", type: "Group", capacity: 8, openTime: "09:00", closeTime: "21:00", maxDurationMins: 180, icon: "⌂" }
];

const STORAGE_KEY = "studySpaceReservations";
const CHECK_IN_GRACE_MINS = 15;

const roomList = document.getElementById("room-list");
const roomSelect = document.getElementById("room-select");
const bookingForm = document.getElementById("booking-form");
const formMessage = document.getElementById("form-message");
const reservationList = document.getElementById("reservation-list");

function dateOffset(days) {
  const date = new Date();
  date.setDate(date.getDate() + days);
  return formatDate(date);
}

function formatDate(date) {
  const year = date.getFullYear();
  const month = String(date.getMonth() + 1).padStart(2, "0");
  const day = String(date.getDate()).padStart(2, "0");
  return `${year}-${month}-${day}`;
}

function getSeedReservations() {
  // Six sample records required for the assignment. They are demo data.
  return [
    { id: 101, roomId: 1, studentName: "Ayesha Khan", date: dateOffset(0), startTime: "09:00", endTime: "10:00", attendees: 1, status: "booked" },
    { id: 102, roomId: 2, studentName: "Ali Raza", date: dateOffset(0), startTime: "11:00", endTime: "12:30", attendees: 2, status: "booked" },
    { id: 103, roomId: 3, studentName: "Sara Ahmed", date: dateOffset(1), startTime: "10:00", endTime: "12:00", attendees: 5, status: "booked" },
    { id: 104, roomId: 4, studentName: "Usman Tariq", date: dateOffset(1), startTime: "13:00", endTime: "14:00", attendees: 3, status: "booked" },
    { id: 105, roomId: 5, studentName: "Hira Noor", date: dateOffset(2), startTime: "15:00", endTime: "16:00", attendees: 1, status: "checked-in" },
    { id: 106, roomId: 6, studentName: "Hamza Malik", date: dateOffset(2), startTime: "17:00", endTime: "19:00", attendees: 6, status: "cancelled" }
  ];
}

function loadReservations() {
  try {
    const saved = localStorage.getItem(STORAGE_KEY);
    return saved ? JSON.parse(saved) : getSeedReservations();
  } catch (error) {
    console.error("Could not load saved reservations:", error);
    return getSeedReservations();
  }
}

let reservations = loadReservations();

function saveReservations() {
  try {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(reservations));
  } catch (error) {
    console.error("Could not save reservations:", error);
    showMessage("Your browser could not save the reservation. Check your storage settings.", "error");
  }
}

function minutes(time) {
  const [hours, mins] = time.split(":").map(Number);
  return hours * 60 + mins;
}

function roomById(id) {
  return rooms.find(room => room.id === Number(id));
}

function isActive(reservation) {
  return reservation.status === "booked" || reservation.status === "checked-in";
}

function validateBooking(data) {
  const room = roomById(data.roomId);
  if (!room) return "Please select a valid study space.";
  if (!data.studentName.trim()) return "Please enter your name.";
  if (!data.date || !data.startTime || !data.endTime) return "Please complete all date and time fields.";

  const start = minutes(data.startTime);
  const end = minutes(data.endTime);
  if (end <= start) return "End time must be later than start time.";

  const today = formatDate(new Date());
  if (data.date < today) return "You cannot make a reservation for a past date.";

  if (start < minutes(room.openTime) || end > minutes(room.closeTime)) {
    return `This room is open from ${room.openTime} to ${room.closeTime}.`;
  }

  if (end - start > room.maxDurationMins) {
    return `The maximum booking duration for this room is ${room.maxDurationMins / 60} hours.`;
  }

  if (data.attendees < 1 || data.attendees > room.capacity) {
    return `This room can accommodate 1 to ${room.capacity} people.`;
  }

  const conflict = reservations.some(existing => {
    if (!isActive(existing)) return false;
    if (existing.roomId !== Number(data.roomId) || existing.date !== data.date) return false;
    // Two time ranges overlap if the new start is before the old end
    // AND the new end is after the old start.
    return start < minutes(existing.endTime) && end > minutes(existing.startTime);
  });

  if (conflict) return "This room is already booked during that time. Please choose another time.";
  return "";
}

function showMessage(message, type) {
  formMessage.textContent = message;
  formMessage.className = `form-message ${type || ""}`;
}

function renderRoomOptions() {
  roomSelect.innerHTML = '<option value="">Select a room</option>';
  rooms.forEach(room => {
    const option = document.createElement("option");
    option.value = room.id;
    option.textContent = `${room.name} · Capacity ${room.capacity}`;
    roomSelect.appendChild(option);
  });
}

function renderRooms() {
  const minCapacity = Number(document.getElementById("capacity-filter").value);
  const type = document.getElementById("type-filter").value;
  const search = document.getElementById("room-search").value.trim().toLowerCase();

  const filtered = rooms.filter(room =>
    room.capacity >= minCapacity &&
    (type === "all" || room.type === type) &&
    room.name.toLowerCase().includes(search)
  );

  roomList.innerHTML = "";
  if (filtered.length === 0) {
    roomList.innerHTML = '<p class="empty-state">No study spaces match your filters. Try changing your search.</p>';
    return;
  }

  filtered.forEach(room => {
    const card = document.createElement("article");
    card.className = "room-card";
    card.innerHTML = `
      <div class="room-visual" aria-hidden="true">${room.icon}</div>
      <div class="room-info">
        <div class="room-top"><h3>${room.name}</h3><span class="tag">${room.type}</span></div>
        <div class="room-meta"><span>♧ ${room.capacity} ${room.capacity === 1 ? "person" : "people"}</span><span>◷ ${room.openTime}–${room.closeTime}</span><span>Max ${room.maxDurationMins / 60}h</span></div>
        <a class="text-link" href="#booking" data-book-room="${room.id}">Reserve this space →</a>
      </div>`;
    roomList.appendChild(card);
  });
}

function updateStats() {
  document.getElementById("room-count").textContent = rooms.length;
  const today = formatDate(new Date());
  const bookedToday = reservations.filter(r => r.date === today && isActive(r)).length;
  document.getElementById("available-count").textContent = Math.max(rooms.length - bookedToday, 0);
  document.getElementById("reservation-count").textContent = reservations.filter(isActive).length;
}

function updateNoShows() {
  const now = new Date();
  let changed = false;

  reservations.forEach(reservation => {
    if (reservation.status !== "booked") return;
    const startDateTime = new Date(`${reservation.date}T${reservation.startTime}:00`);
    const minutesLate = (now - startDateTime) / 60000;
    if (minutesLate > CHECK_IN_GRACE_MINS) {
      reservation.status = "no-show";
      changed = true;
    }
  });

  if (changed) saveReservations();
}

function renderReservations() {
  updateNoShows();
  reservationList.innerHTML = "";
  const visibleReservations = [...reservations].sort((a, b) =>
    (a.date + a.startTime).localeCompare(b.date + b.startTime)
  );

  document.getElementById("my-reservation-count").textContent =
    `${visibleReservations.length} ${visibleReservations.length === 1 ? "reservation" : "reservations"}`;

  if (visibleReservations.length === 0) {
    reservationList.innerHTML = '<p class="empty-state">You do not have any reservations yet. Book a study space above.</p>';
    updateStats();
    return;
  }

  visibleReservations.forEach(reservation => {
    const room = roomById(reservation.roomId);
    const card = document.createElement("article");
    card.className = "reservation-card";

    const details = document.createElement("div");
    const heading = document.createElement("h3");
    heading.textContent = room ? room.name : "Unknown room";
    const detail = document.createElement("p");
    detail.className = "reservation-detail";
    detail.textContent = `${reservation.studentName} · ${reservation.date} · ${reservation.startTime}–${reservation.endTime} · ${reservation.attendees} attendee(s)`;
    const status = document.createElement("span");
    status.className = `status ${reservation.status}`;
    status.textContent = reservation.status;
    details.append(heading, detail, status);

    const actions = document.createElement("div");
    actions.className = "reservation-actions";

    if (reservation.status === "booked") {
      const checkIn = document.createElement("button");
      checkIn.className = "small-button";
      checkIn.type = "button";
      checkIn.textContent = "Check in";
      checkIn.addEventListener("click", () => checkInReservation(reservation.id));
      actions.appendChild(checkIn);

      const cancel = document.createElement("button");
      cancel.className = "small-button danger";
      cancel.type = "button";
      cancel.textContent = "Cancel";
      cancel.addEventListener("click", () => cancelReservation(reservation.id));
      actions.appendChild(cancel);
    }

    card.append(details, actions);
    reservationList.appendChild(card);
  });

  updateStats();
}

function checkInReservation(id) {
  const reservation = reservations.find(item => item.id === id);
  if (!reservation || reservation.status !== "booked") return;

  const now = new Date();
  const start = new Date(`${reservation.date}T${reservation.startTime}:00`);
  const minutesFromStart = (now - start) / 60000;

  if (minutesFromStart < -5) {
    alert("Check-in opens 5 minutes before your booking starts.");
    return;
  }
  if (minutesFromStart > CHECK_IN_GRACE_MINS) {
    reservation.status = "no-show";
    saveReservations();
    renderReservations();
    alert("The check-in grace period has passed. This reservation is now marked as a no-show.");
    return;
  }

  reservation.status = "checked-in";
  saveReservations();
  renderReservations();
}

function cancelReservation(id) {
  const reservation = reservations.find(item => item.id === id);
  if (!reservation || reservation.status !== "booked") return;
  if (!confirm("Are you sure you want to cancel this reservation?")) return;

  reservation.status = "cancelled";
  saveReservations();
  renderReservations();
}

bookingForm.addEventListener("submit", event => {
  event.preventDefault();

  const data = {
    studentName: document.getElementById("student-name").value,
    roomId: Number(roomSelect.value),
    date: document.getElementById("booking-date").value,
    startTime: document.getElementById("start-time").value,
    endTime: document.getElementById("end-time").value,
    attendees: Number(document.getElementById("attendees").value)
  };

  const error = validateBooking(data);
  if (error) {
    showMessage(error, "error");
    return;
  }

  reservations.push({
    id: Date.now(),
    ...data,
    status: "booked"
  });

  saveReservations();
  bookingForm.reset();
  document.getElementById("booking-date").min = formatDate(new Date());
  document.getElementById("attendees").value = 1;
  showMessage("Your study space has been reserved successfully.", "success");
  renderReservations();
  renderRooms();
});

document.getElementById("capacity-filter").addEventListener("change", renderRooms);
document.getElementById("type-filter").addEventListener("change", renderRooms);
document.getElementById("room-search").addEventListener("input", renderRooms);

roomList.addEventListener("click", event => {
  const link = event.target.closest("[data-book-room]");
  if (!link) return;
  roomSelect.value = link.dataset.bookRoom;
});

function initialiseApp() {
  document.getElementById("booking-date").min = formatDate(new Date());
  renderRoomOptions();
  renderRooms();
  renderReservations();
  updateStats();
}

initialiseApp();
