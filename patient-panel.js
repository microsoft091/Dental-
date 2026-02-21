// Patient Panel functionality
let removedTeeth = [];

document.addEventListener('DOMContentLoaded', async () => {
    await checkAuth();
    await loadPatientData();
    await loadHealthQuestionnaire();
    await loadAppointments();
    await loadNotifications();
    renderDentalChart();
    setupProfileUpload();
    setupRescheduleModal();
});

async function checkAuth() {
    try {
        const res = await fetch('api.php?action=check_auth');
        const data = await res.json();
        if (!data.authenticated || data.user.role !== 'patient') {
            window.location.href = 'login.html';
        } else {
            document.getElementById('userInfo').textContent = data.user.full_name;
        }
    } catch (e) {
        window.location.href = 'login.html';
    }
}

async function loadPatientData() {
    try {
        const res = await fetch('api.php?action=get_patient_data');
        const data = await res.json();
        if (data.success) {
            const patient = data.patient;
            document.getElementById('patientName').textContent = patient.full_name;
            document.getElementById('patientEmail').textContent = `Email: ${patient.email}`;
            document.getElementById('patientPhone').textContent = patient.phone ? `Phone: ${patient.phone}` : '';
            document.getElementById('patientDOB').textContent = patient.date_of_birth ? `DOB: ${new Date(patient.date_of_birth).toLocaleDateString()}` : '';
            
            if (patient.profile_picture) {
                document.getElementById('profilePicture').src = patient.profile_picture;
                document.getElementById('profilePicture').style.display = 'block';
                document.getElementById('profilePlaceholder').style.display = 'none';
            }
            
            if (data.removed_teeth) {
                removedTeeth = data.removed_teeth;
            }
        }
    } catch (e) {
        console.error('Failed to load patient data:', e);
    }
}

async function loadHealthQuestionnaire() {
    try {
        const res = await fetch('api.php?action=get_health_questionnaire');
        const data = await res.json();
        if (data.success && data.questionnaire) {
            const q = data.questionnaire;
            const questions = [
                { text: 'Do you have fever or are you feeling feverish?', value: q.fever },
                { text: 'Do you have cough or shortness of breath? Do you have sore throat?', value: q.cough_shortness_breath },
                { text: 'Do you have loss sense of taste or smell?', value: q.loss_taste_smell },
                { text: 'Have you had a positive for COVID-19 test for active virus in the past 10 days?', value: q.covid_positive_10days },
                { text: 'Have you been around anyone else with these symptoms in the last 14 days? Are you living with them?', value: q.around_symptoms_14days }
            ];
            
            const container = document.getElementById('healthQuestionnaire');
            container.innerHTML = questions.map((q, i) => `
                <div class="health-item question">${i + 1}. ${q.text}</div>
                <div class="health-item answer ${q.value ? 'yes' : 'no'}">${q.value ? 'Yes' : 'No'}</div>
            `).join('');
        } else {
            document.getElementById('healthQuestionnaire').innerHTML = '<p style="color:var(--muted);">No health questionnaire submitted yet.</p>';
        }
    } catch (e) {
        console.error('Failed to load health questionnaire:', e);
    }
}

async function loadAppointments() {
    try {
        const res = await fetch('api.php?action=get_patient_appointments');
        const data = await res.json();
        if (data.success) {
            const container = document.getElementById('appointmentsList');
            if (data.appointments.length === 0) {
                container.innerHTML = '<p style="color:var(--muted);">No appointments yet.</p>';
            } else {
                container.innerHTML = data.appointments.map(apt => {
                    const canRescheduleOrCancel = (apt.status === 'pending' || apt.status === 'confirmed');
                    const timeStr = typeof apt.appointment_time === 'string' ? apt.appointment_time.substring(0, 5) : apt.appointment_time;
                    return `
                    <div class="appointment-card" data-id="${apt.id}">
                        <div class="appointment-info">
                            <h4>${apt.procedure_name}</h4>
                            <p><strong>Date:</strong> ${new Date(apt.appointment_date).toLocaleDateString()}</p>
                            <p><strong>Time:</strong> ${timeStr}</p>
                            ${canRescheduleOrCancel ? `
                            <div class="appointment-actions">
                                <button type="button" class="btn btn-primary btn-sm rescheduleBtn" data-id="${apt.id}">Reschedule</button>
                                <button type="button" class="btn btn-ghost btn-sm cancelBtn" data-id="${apt.id}">Cancel</button>
                            </div>
                            ` : ''}
                        </div>
                        <span class="status-badge status-${apt.status}">${apt.status}</span>
                    </div>
                `;
                }).join('');
                container.querySelectorAll('.rescheduleBtn').forEach(btn => {
                    btn.addEventListener('click', () => openRescheduleModal(btn.dataset.id));
                });
                container.querySelectorAll('.cancelBtn').forEach(btn => {
                    btn.addEventListener('click', () => cancelAppointment(btn.dataset.id));
                });
            }
        }
    } catch (e) {
        console.error('Failed to load appointments:', e);
    }
}

async function loadNotifications() {
    try {
        const res = await fetch('api.php?action=get_notifications');
        const data = await res.json();
        const container = document.getElementById('notificationsList');
        if (!data.success || !data.notifications || data.notifications.length === 0) {
            container.innerHTML = '<p style="color:var(--muted);">No notifications.</p>';
            return;
        }
        container.innerHTML = data.notifications.map(n => `
            <div class="notification-item ${n.status === 'unread' ? 'unread' : ''}" data-id="${n.id}">
                <div>
                    <div class="title">${n.title || n.type}</div>
                    <div class="message">${n.message || ''}</div>
                    <div class="meta">${new Date(n.created_at).toLocaleString()}</div>
                </div>
                ${n.status === 'unread' ? `<button type="button" class="btn btn-ghost btn-sm markReadBtn" data-id="${n.id}">Mark read</button>` : ''}
            </div>
        `).join('');
        container.querySelectorAll('.markReadBtn').forEach(btn => {
            btn.addEventListener('click', async () => {
                await fetch('api.php', { method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify({ action: 'mark_notification_read', notification_id: btn.dataset.id }) });
                await loadNotifications();
            });
        });
    } catch (e) {
        document.getElementById('notificationsList').innerHTML = '<p style="color:var(--muted);">Failed to load notifications.</p>';
    }
}

function openRescheduleModal(appointmentId) {
    document.getElementById('rescheduleAppointmentId').value = appointmentId;
    document.getElementById('rescheduleDate').value = '';
    document.getElementById('rescheduleTime').value = '';
    document.getElementById('rescheduleModal').classList.add('show');
}

function setupRescheduleModal() {
    document.getElementById('rescheduleModalClose').addEventListener('click', () => {
        document.getElementById('rescheduleModal').classList.remove('show');
    });
    document.getElementById('rescheduleSubmit').addEventListener('click', async () => {
        const id = document.getElementById('rescheduleAppointmentId').value;
        const date = document.getElementById('rescheduleDate').value;
        const time = document.getElementById('rescheduleTime').value;
        if (!date || !time) { alert('Please select date and time'); return; }
        const timeFormatted = time.length === 5 ? time : (time + ':00').substring(0, 8);
        try {
            const res = await fetch('api.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({ action: 'reschedule_appointment', appointment_id: id, appointment_date: date, appointment_time: timeFormatted })
            });
            const data = await res.json();
            if (data.success) {
                document.getElementById('rescheduleModal').classList.remove('show');
                await loadAppointments();
                await loadNotifications();
                alert('Appointment rescheduled.');
            } else {
                alert(data.message || 'Failed to reschedule');
            }
        } catch (e) {
            alert('Failed to reschedule');
        }
    });
}

async function cancelAppointment(appointmentId) {
    if (!confirm('Cancel this appointment?')) return;
    const reason = prompt('Reason for cancellation (optional):') || '';
    try {
        const res = await fetch('api.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({ action: 'cancel_appointment', appointment_id: appointmentId, reason: reason })
        });
        const data = await res.json();
        if (data.success) {
            await loadAppointments();
            await loadNotifications();
            alert('Appointment cancelled.');
        } else {
            alert(data.message || 'Failed to cancel');
        }
    } catch (e) {
        alert('Failed to cancel');
    }
}

function renderDentalChart() {
    // Upper arch: 1-16 (right to left)
    const upperArch = document.getElementById('upperArch');
    upperArch.innerHTML = '';
    for (let i = 1; i <= 16; i++) {
        const tooth = createToothElement(i, i <= 8);
        upperArch.appendChild(tooth);
    }
    
    // Lower arch: 17-32 (left to right)
    const lowerArch = document.getElementById('lowerArch');
    lowerArch.innerHTML = '';
    for (let i = 17; i <= 32; i++) {
        const tooth = createToothElement(i, i <= 24);
        lowerArch.appendChild(tooth);
    }
}

function createToothElement(number, isRightSide) {
    const div = document.createElement('div');
    div.className = `tooth ${removedTeeth.includes(number) ? 'removed' : ''}`;
    div.dataset.tooth = number;
    
    const isRemoved = removedTeeth.includes(number);
    
    div.innerHTML = `
        <div class="tooth-number">${number}</div>
        <svg viewBox="0 0 40 60" xmlns="http://www.w3.org/2000/svg">
            <rect x="5" y="5" width="30" height="25" rx="5" class="tooth-crown" 
                  fill="${isRemoved ? '#ffc107' : '#ffffff'}" 
                  stroke="${isRemoved ? '#ff9800' : '#4caf50'}" 
                  stroke-width="${isRemoved ? '2' : '1.5'}" />
            <path d="M 20 30 L 15 50 L 25 50 Z" class="tooth-root" 
                  fill="none" 
                  stroke="${isRemoved ? '#ff9800' : '#4caf50'}" 
                  stroke-width="${isRemoved ? '2' : '1.5'}"
                  ${isRemoved ? 'stroke-dasharray="5,5"' : ''} />
        </svg>
    `;
    
    div.addEventListener('click', () => {
        toggleToothRemoved(number);
    });
    
    return div;
}

function toggleToothRemoved(number) {
    const index = removedTeeth.indexOf(number);
    if (index > -1) {
        removedTeeth.splice(index, 1);
    } else {
        removedTeeth.push(number);
    }
    renderDentalChart();
}

function setupProfileUpload() {
    document.getElementById('profileUpload').addEventListener('change', async (e) => {
        const file = e.target.files[0];
        if (!file) return;
        
        if (file.size > 5 * 1024 * 1024) {
            alert('Image size must be less than 5MB');
            return;
        }
        
        const formData = new FormData();
        formData.append('action', 'upload_profile_picture');
        formData.append('profile_picture', file);
        
        try {
            const res = await fetch('api.php', {
                method: 'POST',
                body: formData
            });
            
            const data = await res.json();
            if (data.success) {
                document.getElementById('profilePicture').src = data.url;
                document.getElementById('profilePicture').style.display = 'block';
                document.getElementById('profilePlaceholder').style.display = 'none';
            } else {
                alert('Failed to upload profile picture');
            }
        } catch (e) {
            console.error('Upload failed:', e);
            alert('Failed to upload profile picture');
        }
    });
}

document.getElementById('saveTeeth').addEventListener('click', async () => {
    try {
        const res = await fetch('api.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({
                action: 'save_removed_teeth',
                removed_teeth: removedTeeth
            })
        });
        
        const data = await res.json();
        if (data.success) {
            alert('Dental chart updated successfully!');
        } else {
            alert('Failed to save dental chart');
        }
    } catch (e) {
        console.error('Save failed:', e);
        alert('Failed to save dental chart');
    }
});

document.getElementById('logoutBtn').addEventListener('click', async () => {
    await fetch('auth.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'action=logout'
    });
    window.location.href = 'index.html';
});
