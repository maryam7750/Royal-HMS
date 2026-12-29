
document.addEventListener("DOMContentLoaded", function () {

    const checkIn = document.getElementById("check_in");
    const checkOut = document.getElementById("check_out");
    const guests = document.getElementById("guests");
    const roomInputs = document.querySelectorAll('input[name="room_id"]');

    const summaryRoom = document.getElementById("summaryRoom");
    const summaryCheckin = document.getElementById("summaryCheckin");
    const summaryCheckout = document.getElementById("summaryCheckout");
    const summaryGuests = document.getElementById("summaryGuests");
    const summaryNights = document.getElementById("summaryNights");
    const summaryTotal = document.getElementById("summaryTotal");

    const form = document.getElementById("bookingForm");

    function updateSummary() {

        const selectedRoom = document.querySelector(
            'input[name="room_id"]:checked'
        );

        let price = 0;

        if (selectedRoom) {
            const roomCard = selectedRoom.closest(".room-option");
            const roomName = roomCard.querySelector(".room-info h4").textContent;

            price = parseFloat(selectedRoom.dataset.price);

            summaryRoom.textContent = roomName;
        } else {
            summaryRoom.textContent = "Not selected";
        }

        summaryCheckin.textContent = checkIn.value || "--";
        summaryCheckout.textContent = checkOut.value || "--";
        summaryGuests.textContent = guests.value || "0";

        let nights = 0;

        if (checkIn.value && checkOut.value) {
            const start = new Date(checkIn.value + "T00:00:00");
            const end = new Date(checkOut.value + "T00:00:00");

            const difference = end - start;

            if (difference > 0) {
                nights = Math.round(
                    difference / (1000 * 60 * 60 * 24)
                );
            }
        }

        summaryNights.textContent = nights;

        const total = nights * price;

        summaryTotal.textContent =
            "$" + total.toFixed(2);
    }

    function updateCheckoutMin() {

        if (!checkIn.value) return;

        const nextDay = new Date(checkIn.value + "T00:00:00");

        nextDay.setDate(nextDay.getDate() + 1);

        const minDate =
            nextDay.getFullYear() + "-" +
            String(nextDay.getMonth() + 1).padStart(2, "0") + "-" +
            String(nextDay.getDate()).padStart(2, "0");

        checkOut.min = minDate;

        if (checkOut.value && checkOut.value < minDate) {
            checkOut.value = "";
        }

        updateSummary();
    }

    checkIn.addEventListener("change", updateCheckoutMin);

    checkOut.addEventListener("change", updateSummary);

    guests.addEventListener("change", updateSummary);

    roomInputs.forEach(function (room) {
        room.addEventListener("change", updateSummary);
    });

    form.addEventListener("submit", function (event) {

        const selectedRoom = document.querySelector(
            'input[name="room_id"]:checked'
        );

        if (!selectedRoom) {
            event.preventDefault();
            alert("Please select a room.");
            return;
        }

        if (!checkIn.value || !checkOut.value) {
            event.preventDefault();
            alert("Please select check-in and check-out dates.");
            return;
        }

        if (checkOut.value <= checkIn.value) {
            event.preventDefault();
            alert("Check-out must be after check-in.");
            return;
        }

        if (!guests.value || Number(guests.value) < 1) {
            event.preventDefault();
            alert("Please select the number of guests.");
            return;
        }

        const capacity = Number(selectedRoom.dataset.capacity);

        if (Number(guests.value) > capacity) {
            event.preventDefault();
            alert("The selected room cannot accommodate that many guests.");
            return;
        }

        const confirmed = confirm(
            "Are you sure you want to submit this booking?"
        );

        if (!confirmed) {
            event.preventDefault();
        }
    });

    updateCheckoutMin();
    updateSummary();

});
