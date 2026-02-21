let currentUserRole = 'staff';

// Admin panel functionality
document.addEventListener('DOMContentLoaded', async () => {
    await checkAuth();
    setupNavigation();
    await loadAppointments();
    await loadPatients();
    setupAvailabilityForm();
    setupReports();
    setupAuditLog();
    setupUsersSection();
});

async function checkAuth() {
    try {
        const res = await fetch('api.php?action=check_auth');
        const data = await res.json();
        if (!data.authenticated || (data.user.role !== 'admin' && data.user.role !== 'staff' && data.user.role !== 'dentist')) {
            window.location.href = 'login.html';
        } else {
            currentUserRole = data.user.role;
            document.getElementById('userInfo').textContent = data.user.full_name + ' (' + data.user.role + ')';
            if (data.user.role === 'admin') {
                document.getElementById('navUsers').style.display = 'inline-flex';
                document.getElementById('navAudit').style.display = 'inline-flex';
            }
        }
    } catch (e) {
        window.location.href = 'login.html';
    }
}

function setupNavigation() {
    document.querySelectorAll('.admin-nav button').forEach(btn => {
        btn.addEventListener('click', () => {
            document.querySelectorAll('.admin-nav button').forEach(b => b.classList.remove('active'));
            document.querySelectorAll('.admin-section').forEach(s => s.classList.remove('active'));
            btn.classList.add('active');
            document.getElementById(btn.dataset.section).classList.add('active');
            if (btn.dataset.section === 'users' && currentUserRole === 'admin') loadUsers();
        });
    });
}

async function loadAppointments() {
    try {
        const res = await fetch('api.php?action=admin_get_appointments');
        const data = await res.json();
        if (data.success) {
            renderAppointments(data.appointments);
        }
    } catch (e) {
        console.error('Failed to load appointments:', e);
    }
}

function renderAppointments(appointments) {
    const container = document.getElementById('appointmentsTable');
    if (appointments.length === 0) {
        container.innerHTML = '<p>No appointments found.</p>';
        return;
    }
    
    const html = `
        <table>
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Time</th>
                    <th>Patient</th>
                    <th>Procedure</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                ${appointments.map(a => `
                    <tr>
                        <td>${new Date(a.appointment_date).toLocaleDateString()}</td>
                        <td>${a.appointment_time}</td>
                        <td>${a.full_name}<br><small>${a.email}</small></td>
                        <td>${a.procedure_name}</td>
                        <td><span class="status-badge status-${a.status}">${a.status}</span></td>
                        <td>
                            <select class="status-select" data-id="${a.id}" style="padding:0.4rem; border-radius:4px;">
                                <option value="pending" ${a.status === 'pending' ? 'selected' : ''}>Pending</option>
                                <option value="confirmed" ${a.status === 'confirmed' ? 'selected' : ''}>Confirmed</option>
                                <option value="completed" ${a.status === 'completed' ? 'selected' : ''}>Completed</option>
                                <option value="cancelled" ${a.status === 'cancelled' ? 'selected' : ''}>Cancelled</option>
                                <option value="no_show" ${a.status === 'no_show' ? 'selected' : ''}>No-show</option>
                            </select>
                        </td>
                    </tr>
                `).join('')}
            </tbody>
        </table>
    `;
    
    container.innerHTML = html;
    
    // Add change handlers
    container.querySelectorAll('.status-select').forEach(select => {
        select.addEventListener('change', async () => {
            const res = await fetch('api.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    action: 'admin_update_appointment',
                    appointment_id: select.dataset.id,
                    status: select.value
                })
            });
            const data = await res.json();
            if (data.success) {
                await loadAppointments();
            } else {
                alert('Failed to update appointment');
            }
        });
    });
}

async function loadPatients() {
    try {
        const res = await fetch('api.php?action=admin_get_patients');
        const data = await res.json();
        if (data.success) {
            renderPatients(data.patients);
        }
    } catch (e) {
        console.error('Failed to load patients:', e);
    }
}

function renderPatients(patients) {
    const container = document.getElementById('patientsTable');
    if (patients.length === 0) {
        container.innerHTML = '<p>No patients found.</p>';
        return;
    }
    
    const html = `
        <table>
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Phone</th>
                    <th>Date of Birth</th>
                    <th>Registered</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                ${patients.map(p => `
                    <tr>
                        <td>${p.full_name}</td>
                        <td>${p.email}</td>
                        <td>${p.phone || '-'}</td>
                        <td>${p.date_of_birth ? new Date(p.date_of_birth).toLocaleDateString() : '-'}</td>
                        <td>${new Date(p.created_at).toLocaleDateString()}</td>
                        <td><button type="button" class="btn btn-sm btn-primary viewProfileBtn" data-id="${p.id}">Profile & treatments</button></td>
                    </tr>
                `).join('')}
            </tbody>
        </table>
    `;
    
    container.innerHTML = html;
    container.querySelectorAll('.viewProfileBtn').forEach(btn => {
        btn.addEventListener('click', () => openPatientProfile(btn.dataset.id));
    });
}

async function openPatientProfile(patientId) {
    const modal = document.getElementById('patientProfileModal');
    const content = document.getElementById('profileModalContent');
    const title = document.getElementById('profileModalTitle');
    modal.classList.remove('hide');
    content.innerHTML = 'Loading...';
    document.getElementById('treatmentPatientId').value = patientId;
    document.getElementById('treatmentDate').value = new Date().toISOString().slice(0, 10);
    try {
        const res = await fetch(`api.php?action=get_patient_profile&patient_id=${patientId}`);
        const data = await res.json();
        if (!data.success) {
            content.innerHTML = '<p>Failed to load profile.</p>';
            return;
        }
        const p = data.patient;
        title.textContent = p.full_name + ' – Profile & treatments';
        const treatmentsHtml = (data.treatments && data.treatments.length) ? `
            <table><thead><tr><th>Date</th><th>Procedure</th><th>Tooth/area</th><th>Notes</th></tr></thead><tbody>
            ${data.treatments.map(t => `<tr><td>${t.record_date}</td><td>${t.procedure_name || '-'}</td><td>${t.tooth_area || '-'}</td><td>${t.notes || '-'}</td></tr>`).join('')}
            </tbody></table>
        ` : '<p>No treatment records yet.</p>';
        content.innerHTML = `
            <p><strong>Email:</strong> ${p.email} &nbsp; <strong>Phone:</strong> ${p.phone || '-'} &nbsp; <strong>DOB:</strong> ${p.date_of_birth || '-'}</p>
            <h4 style="margin-top:1rem;">Treatment records</h4>
            ${treatmentsHtml}
            <h4 style="margin-top:1rem;">Recent appointments</h4>
            ${(data.appointments && data.appointments.length) ? `<ul>${data.appointments.slice(0, 10).map(a => `<li>${a.appointment_date} ${a.appointment_time} – ${a.procedure_name} (${a.status})</li>`).join('')}</ul>` : '<p>None.</p>'}
        `;
    } catch (e) {
        content.innerHTML = '<p>Failed to load profile.</p>';
    }
}

function closePatientProfileModal() {
    document.getElementById('patientProfileModal').classList.add('hide');
}

document.getElementById('closeProfileModal').addEventListener('click', closePatientProfileModal);

document.getElementById('addTreatmentForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const patientId = document.getElementById('treatmentPatientId').value;
    const recordDate = document.getElementById('treatmentDate').value;
    const procedureName = document.getElementById('treatmentProcedureName').value.trim();
    const toothArea = document.getElementById('treatmentToothArea').value.trim();
    const notes = document.getElementById('treatmentNotes').value.trim();
    const res = await fetch('api.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({
            action: 'add_treatment_record',
            patient_id: patientId,
            record_date: recordDate,
            procedure_name: procedureName,
            tooth_area: toothArea,
            notes: notes
        })
    });
    const data = await res.json();
    if (data.success) {
        document.getElementById('treatmentProcedureName').value = '';
        document.getElementById('treatmentToothArea').value = '';
        document.getElementById('treatmentNotes').value = '';
        openPatientProfile(patientId);
    } else {
        alert(data.message || 'Failed to add record');
    }
});

function setupAvailabilityForm() {
    document.getElementById('availabilityForm').addEventListener('submit', async (e) => {
        e.preventDefault();
        const formData = new FormData(e.target);
        const slots = document.getElementById('timeSlots').value.split('\n').map(s => s.trim()).filter(s => s);
        
        const data = {
            action: 'admin_update_availability',
            date: document.getElementById('availDate').value,
            max_patients: parseInt(document.getElementById('maxPatients').value),
            available_slots: slots,
            is_available: document.getElementById('isAvailable').checked
        };
        
        const res = await fetch('api.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(data)
        });
        
        const result = await res.json();
        if (result.success) {
            alert('Availability updated successfully!');
            e.target.reset();
        } else {
            alert(result.message || 'Failed to update availability');
        }
    });
}

function setupReports() {
    document.getElementById('reportDate').value = new Date().toISOString().slice(0, 10);
    const mon = new Date();
    mon.setDate(mon.getDate() - mon.getDay() + (mon.getDay() === 0 ? -6 : 1));
    document.getElementById('reportStart').value = mon.toISOString().slice(0, 10);
    const sun = new Date(mon);
    sun.setDate(mon.getDate() + 6);
    document.getElementById('reportEnd').value = sun.toISOString().slice(0, 10);

    document.querySelectorAll('.report-tab').forEach(btn => {
        btn.addEventListener('click', () => {
            document.querySelectorAll('.report-tab').forEach(b => b.classList.remove('active'));
            document.querySelectorAll('.report-panel').forEach(p => { p.style.display = 'none'; });
            btn.classList.add('active');
            const r = btn.dataset.report;
            if (r === 'daily') document.getElementById('reportDaily').style.display = 'block';
            else if (r === 'weekly') document.getElementById('reportWeekly').style.display = 'block';
            else document.getElementById('reportTrends').style.display = 'block';
        });
    });

    document.getElementById('loadDailyReport').addEventListener('click', async () => {
        const date = document.getElementById('reportDate').value;
        const res = await fetch(`api.php?action=report_daily&date=${date}`);
        const data = await res.json();
        const el = document.getElementById('dailyReportContent');
        if (!data.success) { el.innerHTML = '<p>Failed to load report.</p>'; return; }
        const counts = data.counts || {};
        el.innerHTML = `
            <p><strong>Counts:</strong> Pending: ${counts.pending || 0}, Confirmed: ${counts.confirmed || 0}, Completed: ${counts.completed || 0}, Cancelled: ${counts.cancelled || 0}, No-show: ${counts.no_show || 0}</p>
            <table><thead><tr><th>Time</th><th>Patient</th><th>Procedure</th><th>Status</th></tr></thead><tbody>
            ${(data.appointments || []).map(a => `<tr><td>${a.appointment_time}</td><td>${a.full_name}</td><td>${a.procedure_name}</td><td><span class="status-badge status-${a.status}">${a.status}</span></td></tr>`).join('')}
            </tbody></table>
        `;
    });

    document.getElementById('loadWeeklyReport').addEventListener('click', async () => {
        const start = document.getElementById('reportStart').value;
        const end = document.getElementById('reportEnd').value;
        const res = await fetch(`api.php?action=report_weekly&start=${start}&end=${end}`);
        const data = await res.json();
        const el = document.getElementById('weeklyReportContent');
        if (!data.success) { el.innerHTML = '<p>Failed to load report.</p>'; return; }
        const counts = data.counts || {};
        el.innerHTML = `
            <p><strong>Counts:</strong> Pending: ${counts.pending || 0}, Confirmed: ${counts.confirmed || 0}, Completed: ${counts.completed || 0}, Cancelled: ${counts.cancelled || 0}, No-show: ${counts.no_show || 0}</p>
            <table><thead><tr><th>Date</th><th>Time</th><th>Patient</th><th>Procedure</th><th>Status</th></tr></thead><tbody>
            ${(data.appointments || []).map(a => `<tr><td>${a.appointment_date}</td><td>${a.appointment_time}</td><td>${a.full_name}</td><td>${a.procedure_name}</td><td><span class="status-badge status-${a.status}">${a.status}</span></td></tr>`).join('')}
            </tbody></table>
        `;
    });

    document.getElementById('loadTrendsReport').addEventListener('click', async () => {
        const days = document.getElementById('reportDays').value;
        const res = await fetch(`api.php?action=report_trends&days=${days}`);
        const data = await res.json();
        const el = document.getElementById('trendsReportContent');
        if (!data.success) { el.innerHTML = '<p>Failed to load report.</p>'; return; }
        const dayNames = ['Sun','Mon','Tue','Wed','Thu','Fri','Sat'];
        const busiest = (data.busiest_days || []).map(d => dayNames[d.dow - 1] + ': ' + d.cnt).join(', ');
        const procedures = (data.common_procedures || []).map(p => p.name + ': ' + p.cnt).join(', ');
        el.innerHTML = `<p><strong>Busiest days (by count):</strong> ${busiest || '-'}</p><p><strong>Most common procedures:</strong> ${procedures || '-'}</p>`;
    });
}

function setupAuditLog() {
    document.getElementById('loadAuditLog').addEventListener('click', async () => {
        const entity = document.getElementById('auditEntity').value.trim();
        const from = document.getElementById('auditFrom').value;
        const to = document.getElementById('auditTo').value;
        let url = 'api.php?action=get_audit_log&limit=100';
        if (entity) url += '&entity=' + encodeURIComponent(entity);
        if (from) url += '&from=' + encodeURIComponent(from + ' 00:00:00');
        if (to) url += '&to=' + encodeURIComponent(to + ' 23:59:59');
        const res = await fetch(url);
        const data = await res.json();
        const el = document.getElementById('auditLogContent');
        if (!data.success) { el.innerHTML = '<p>Unauthorized or failed.</p>'; return; }
        if (!data.logs || data.logs.length === 0) { el.innerHTML = '<p>No audit entries.</p>'; return; }
        el.innerHTML = `
            <table><thead><tr><th>Time</th><th>Actor</th><th>Action</th><th>Entity</th><th>Entity ID</th><th>Details</th></tr></thead><tbody>
            ${data.logs.map(l => `<tr><td>${l.created_at}</td><td>${l.actor_email || l.actor_user_id || '-'}</td><td>${l.action}</td><td>${l.entity}</td><td>${l.entity_id || '-'}</td><td>${l.details || '-'}</td></tr>`).join('')}
            </tbody></table>
        `;
    });
}

function setupUsersSection() {
    const form = document.getElementById('createUserForm');
    if (!form) return;
    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const res = await fetch('api.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({
                action: 'admin_create_user',
                email: document.getElementById('newUserEmail').value.trim(),
                password: document.getElementById('newUserPassword').value,
                full_name: document.getElementById('newUserName').value.trim(),
                role: document.getElementById('newUserRole').value
            })
        });
        const data = await res.json();
        if (data.success) {
            alert('User created.');
            form.reset();
            loadUsers();
        } else {
            alert(data.message || 'Failed to create user');
        }
    });
}

async function loadUsers() {
    if (currentUserRole !== 'admin') return;
    try {
        const res = await fetch('api.php?action=admin_get_users');
        const data = await res.json();
        const container = document.getElementById('usersTable');
        if (!data.success || !container) return;
        if (!data.users || data.users.length === 0) { container.innerHTML = '<p>No users.</p>'; return; }
        container.innerHTML = `
            <table><thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Created</th></tr></thead><tbody>
            ${data.users.map(u => `<tr><td>${u.full_name}</td><td>${u.email}</td><td>${u.role}</td><td>${new Date(u.created_at).toLocaleDateString()}</td></tr>`).join('')}
            </tbody></table>
        `;
    } catch (e) { console.error(e); }
}
