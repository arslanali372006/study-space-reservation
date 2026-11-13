# Design Note — StudySpace

## User and problem
The intended user is a university student who needs a quiet individual seat or a room for group study. Students need to see the available spaces, check their capacity and opening hours, and reserve a suitable time without overlapping bookings.

## Core workflow
1. Browse study spaces.
2. Filter by room type or capacity.
3. Select a room, date, time range, and number of attendees.
4. Submit the form; the browser validates the booking rules.
5. View the reservation, check in, or cancel it.

## WDLC stages
- **Planning and analysis:** identify the student user, reservation problem, and requirements.
- **Design:** plan the page sections, booking form, room data, and reservation data.
- **Development:** implement the interface with HTML, CSS, and vanilla JavaScript.
- **Testing:** test empty fields, invalid times, room capacity, opening hours, overlapping bookings, cancellation, and check-in.
- **Deployment and maintenance:** publish the static site (for example, with GitHub Pages) and improve it based on feedback.

## Client versus server
For Assignment 1, the application runs entirely in the browser. HTML provides the structure, CSS provides the layout, and JavaScript validates input and updates the page. `localStorage` keeps demo reservations in the current browser.

There is no server in this stage. In a later stage, a server should authenticate users, validate reservations centrally, prevent conflicts between different users, and store shared reservation data in a database.

## Extra instructor rule
**Not yet supplied.** Insert the exact extra rule/data variant assigned by the instructor here, then implement and test it. Do not submit this note with the placeholder still present.

## Wireframe
A simple text wireframe:

- Header: StudySpace brand and navigation
- Hero: short introduction and link to browse rooms
- Overview: number of rooms, today's availability, active reservations
- Browse rooms: capacity/type/search filters and room cards
- Booking: student name, room, date, attendees, start and end time
- My reservations: reservation details, status, check-in and cancellation actions
- Footer: course and project identification
