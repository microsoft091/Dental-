// Booking page functionality
let currentDate = new Date();
let selectedDate = null;
let selectedTime = null;
let selectedProcedure = null;
let procedures = [];
let availability = {};

// Initialize
document.addEventListener('DOMContentLoaded', async () => {
    await loadProcedures();
    await checkAuth();
    renderCalendar();
    setupEventListeners();
});

async function checkAuth() {
    try {
        const res = await fetch('api.php?action=check_auth');
        const data = await res.json();
        if (!data.authenticated) {
            window.location.href = 'login.html?redirect=' + encodeURIComponent(window.location.pathname);
        } else {
            document.getElementById('userInfo').textContent = data.user.full_name;
            document.getElementById('logoutBtn').style.display = 'inline-flex';
        }
    } catch (e) {
        console.error('Auth check failed:', e);
        window.location.href = 'login.html';
    }
}

async function loadProcedures() {
    try {
        const res = await fetch('api.php?action=get_procedures');
        const data = await res.json();
        if (data.success) {
            procedures = data.procedures;
            renderProcedures();
        }
    } catch (e) {
        console.error('Failed to load procedures:', e);
    }
}

function renderProcedures() {
    const container = document.getElementById('proceduresList');
    container.innerHTML = procedures.map(p => `
        <div class="procedure-option" data-id="${p.id}">
            <div class="procedure-name">${p.name}</div>
            <div class="procedure-desc">${p.description || ''}</div>
            <div class="procedure-fee">₱${parseFloat(p.fee).toFixed(2)}</div>
        </div>
    `).join('');
    
    container.querySelectorAll('.procedure-option').forEach(el => {
        el.addEventListener('click', async () => {
            container.querySelectorAll('.procedure-option').forEach(e => e.classList.remove('selected'));
            el.classList.add('selected');
            selectedProcedure = procedures.find(p => p.id == el.dataset.id);
            updateBookingSummary();
            await loadRecommendedSlots();
        });
    });
}

async function loadRecommendedSlots() {
    const container = document.getElementById('recommendedSlotsContainer');
    const listEl = document.getElementById('recommendedSlots');
    if (!selectedProcedure || !container || !listEl) return;
    try {
        const res = await fetch(`api.php?action=get_recommended_slots&procedure_id=${selectedProcedure.id}`);
        const data = await res.json();
        if (data.success && data.recommended_slots && data.recommended_slots.length > 0) {
            container.style.display = 'block';
            listEl.innerHTML = data.recommended_slots.map(slot => {
                const dateStr = new Date(slot.date + 'T12:00:00').toLocaleDateString('en-US', { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' });
                const reasons = (slot.reasons || []).join(' • ');
                return `<div class="rec-slot" data-date="${slot.date}" data-time="${slot.time}">
                    <div class="rec-date">${dateStr}</div>
                    <div class="rec-time">${slot.time}</div>
                    ${reasons ? `<div class="rec-reasons">${reasons}</div>` : ''}
                </div>`;
            }).join('');
            listEl.querySelectorAll('.rec-slot').forEach(el => {
                el.addEventListener('click', async () => {
                    selectedDate = el.dataset.date;
                    selectedTime = el.dataset.time;
                    document.querySelectorAll('.rec-slot').forEach(e => e.classList.remove('selected'));
                    el.classList.add('selected');
                    // Show calendar month that contains selected date
                    const d = new Date(selectedDate + 'T12:00:00');
                    if (d.getMonth() !== currentDate.getMonth() || d.getFullYear() !== currentDate.getFullYear()) {
                        currentDate = new Date(d.getFullYear(), d.getMonth(), 1);
                        renderCalendar();
                    }
                    document.querySelectorAll('.calendar-day').forEach(e => e.classList.remove('selected'));
                    const dayEl = document.querySelector(`.calendar-day[data-date="${selectedDate}"]`);
                    if (dayEl) dayEl.classList.add('selected');
                    await loadTimeSlots(selectedDate);
                    renderTimeSlots(availability[selectedDate] || {});
                    document.querySelectorAll('.time-slot').forEach(e => {
                        e.classList.toggle('selected', e.textContent.trim() === selectedTime);
                    });
                    updateBookingSummary();
                });
            });
        } else {
            container.style.display = 'none';
            listEl.innerHTML = '';
        }
    } catch (e) {
        container.style.display = 'none';
        listEl.innerHTML = '';
    }
}

function renderCalendar() {
    const year = currentDate.getFullYear();
    const month = currentDate.getMonth();
    
    document.getElementById('currentMonth').textContent = 
        currentDate.toLocaleDateString('en-US', { month: 'long', year: 'numeric' });
    
    // Weekdays
    const weekdays = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
    document.getElementById('weekdays').innerHTML = weekdays.map(d => `<div style="text-align:center; font-weight:600; padding:0.5rem;">${d}</div>`).join('');
    
    // Days
    const firstDay = new Date(year, month, 1);
    const lastDay = new Date(year, month + 1, 0);
    const startDate = new Date(firstDay);
    startDate.setDate(startDate.getDate() - startDate.getDay());
    
    const days = [];
    const today = new Date();
    today.setHours(0, 0, 0, 0);
    
    for (let i = 0; i < 42; i++) {
        const date = new Date(startDate);
        date.setDate(startDate.getDate() + i);
        const isCurrentMonth = date.getMonth() === month;
        const isPast = date < today;
        const dateStr = date.toISOString().split('T')[0];
        
        days.push(`
            <div class="calendar-day ${!isCurrentMonth ? 'disabled' : ''} ${isPast ? 'disabled' : ''} ${dateStr === selectedDate ? 'selected' : ''} ${dateStr === today.toISOString().split('T')[0] ? 'today' : ''}" 
                 data-date="${dateStr}" ${isPast || !isCurrentMonth ? '' : 'style="cursor:pointer;"'}>
                ${date.getDate()}
            </div>
        `);
    }
    
    document.getElementById('calendarDays').innerHTML = days.join('');
    
    // Add click handlers
    document.querySelectorAll('.calendar-day:not(.disabled)').forEach(el => {
        el.addEventListener('click', async () => {
            selectedDate = el.dataset.date;
            document.querySelectorAll('.calendar-day').forEach(e => e.classList.remove('selected'));
            el.classList.add('selected');
            await loadTimeSlots(selectedDate);
            updateBookingSummary();
        });
    });
}

async function loadTimeSlots(date) {
    try {
        const res = await fetch(`api.php?action=get_availability&date=${date}`);
        const data = await res.json();
        
        if (data.success) {
            availability[date] = data.availability;
            renderTimeSlots(data.availability);
        }
    } catch (e) {
        console.error('Failed to load time slots:', e);
    }
}

function renderTimeSlots(avail) {
    const container = document.getElementById('timeSlots');
    container.innerHTML = '';
    
    if (!avail || !avail.available_slots || avail.available_slots.length === 0) {
        container.innerHTML = '<p style="grid-column:1/-1; color:var(--muted);">No available slots for this date.</p>';
        document.getElementById('timeSlotsContainer').style.display = 'none';
        return;
    }
    
    document.getElementById('timeSlotsContainer').style.display = 'block';
    
    const slots = JSON.parse(avail.available_slots || '[]');
    const bookedSlots = avail.booked_slots || [];
    
    slots.forEach(slot => {
        const isBooked = bookedSlots.includes(slot);
        const el = document.createElement('div');
        el.className = `time-slot ${isBooked ? 'disabled' : ''} ${selectedTime === slot ? 'selected' : ''}`;
        el.textContent = slot;
        if (!isBooked) {
            el.addEventListener('click', () => {
                document.querySelectorAll('.time-slot').forEach(e => e.classList.remove('selected'));
                el.classList.add('selected');
                selectedTime = slot;
                updateBookingSummary();
            });
        }
        container.appendChild(el);
    });
}

function updateBookingSummary() {
    if (selectedProcedure && selectedDate && selectedTime) {
        document.getElementById('proceedBooking').style.display = 'inline-flex';
    } else {
        document.getElementById('proceedBooking').style.display = 'none';
    }
}

function setupEventListeners() {
    document.getElementById('prevMonth').addEventListener('click', () => {
        currentDate.setMonth(currentDate.getMonth() - 1);
        renderCalendar();
    });
    
    document.getElementById('nextMonth').addEventListener('click', () => {
        currentDate.setMonth(currentDate.getMonth() + 1);
        renderCalendar();
    });
    
    document.getElementById('proceedBooking').addEventListener('click', async () => {
        if (!selectedProcedure || !selectedDate || !selectedTime) {
            alert('Please select procedure, date, and time');
            return;
        }
        
        try {
            const res = await fetch('api.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    action: 'book_appointment',
                    procedure_id: selectedProcedure.id,
                    appointment_date: selectedDate,
                    appointment_time: selectedTime
                })
            });
            
            const data = await res.json();
            if (data.success) {
                alert('Appointment booked successfully!');
                window.location.href = 'dashboard.html';
            } else {
                alert(data.message || 'Failed to book appointment');
            }
        } catch (e) {
            console.error('Booking failed:', e);
            alert('Failed to book appointment. Please try again.');
        }
    });
}
