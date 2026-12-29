@extends('admin.layouts.app')

@section('title', 'Edit User')

@section('content')

<!-- Top Bar -->
<div class="top-bar">
  <div class="page-title">
    <h2>Edit User</h2>
    <p class="page-subtitle">Update user information, subscription access, and projects</p>
  </div>
  <a href="{{ route('admin.users.index') }}" class="btn-back">Back to Users</a>
</div>

<!-- Form Section -->
<div class="section">
  <div class="section-header">
    <h3 class="section-title">User Information</h3>
  </div>
  <div class="section-body">

    <form method="POST" action="{{ route('admin.users.update', $user) }}" class="user-form" id="editUserForm">
      @csrf
      @method('PUT')

      <!-- Name Field -->
      <div class="form-group">
        <label for="name" class="form-label">Username</label>
        <input
          type="text"
          id="name"
          name="name"
          class="form-input @error('name') is-invalid @enderror"
          value="{{ old('name', $user->name) }}"
          required
          autofocus
          placeholder="Enter username"
        >
        @error('name')
          <span class="error-message">{{ $message }}</span>
        @enderror
      </div>

      <!-- Email Field -->
      <div class="form-group">
        <label for="email" class="form-label">Email Address</label>
        <input
          type="email"
          id="email"
          name="email"
          class="form-input @error('email') is-invalid @enderror"
          value="{{ old('email', $user->email) }}"
          required
          placeholder="user@smadiment.com"
        >
        @error('email')
          <span class="error-message">{{ $message }}</span>
        @enderror
      </div>

      <!-- Reset Password Section -->
      <div class="form-group">
        <label class="checkbox-label" id="resetPasswordLabel">
          <input
            type="checkbox"
            name="reset_password"
            id="reset_password"
            value="1"
            {{ old('reset_password') ? 'checked' : '' }}
            onchange="togglePasswordPreview()"
          >
          <span class="checkbox-text">
            <strong>Reset Password</strong>
            <small>Centang untuk mengganti password user (minimal 8 karakter, sinkron 100% saat disimpan)</small>
          </span>
        </label>

        <div id="passwordPreviewBox" style="display: none; margin-top: 10px;">
          <div class="password-preview-wrapper">
            <input
              type="text"
              id="passwordPreview"
              name="password"
              minlength="8"
              class="form-input password-preview-input @error('password') is-invalid @enderror"
              value="{{ old('password') }}"
              placeholder="New strong password (min. 8 chars)"
            >
            <button type="button" class="btn-secondary-sm" onclick="regenerateResetPassword()">Generate</button>
            <button type="button" class="btn-copy-password" onclick="copyGeneratedPassword()" id="copyPasswordBtn">Copy</button>
          </div>
          @error('password')
            <span class="error-message">{{ $message }}</span>
          @enderror
          <small class="form-hint">Password ini yang akan langsung tersimpan saat klik Update User.</small>
        </div>
      </div>

      <!-- Access Type & Subscription -->
      @php
        $defaultAccess = old('access_type', $user->trial_ends_at ? 'trial' : 'permanent');
        $currentNoticeDays = 7;
        if ($user->trial_ends_at && $user->subscription_notice_at) {
            $currentNoticeDays = $user->subscription_notice_at->diffInDays($user->trial_ends_at);
        }
      @endphp

      <div class="form-group">
        <label class="form-label">Access Type</label>
        <div class="access-toggle">
          <label class="radio-card">
            <input type="radio" name="access_type" value="trial" {{ $defaultAccess === 'trial' ? 'checked' : '' }} onchange="toggleEditAccessFields()">
            <span>Trial / Timed Subscription</span>
          </label>
          <label class="radio-card">
            <input type="radio" name="access_type" value="permanent" {{ $defaultAccess === 'permanent' ? 'checked' : '' }} onchange="toggleEditAccessFields()">
            <span>Permanent (Unlimited)</span>
          </label>
        </div>
      </div>

      <div class="form-group-row" id="editTrialFieldsRow">
        <div class="flex-1">
          <label for="trial_ends_at" class="form-label">Trial Ends At</label>
          <input
            type="date"
            id="trial_ends_at"
            name="trial_ends_at"
            class="form-input @error('trial_ends_at') is-invalid @enderror"
            value="{{ old('trial_ends_at', $user->trial_ends_at ? $user->trial_ends_at->format('Y-m-d') : '') }}"
          >
          <div class="quick-select-days">
            <button type="button" class="btn-quick-day" onclick="addMonths(1)">+1 Month</button>
            <button type="button" class="btn-quick-day" onclick="addMonths(2)">+2 Months</button>
            <button type="button" class="btn-quick-day" onclick="addMonths(3)">+3 Months</button>
          </div>
          @error('trial_ends_at')
            <span class="error-message">{{ $message }}</span>
          @enderror
        </div>
        <div class="flex-1">
          <label for="notice_days" class="form-label">Notice Reminder</label>
          <select name="notice_days" id="notice_days" class="form-input @error('notice_days') is-invalid @enderror">
            <option value="7" {{ old('notice_days', $currentNoticeDays) == 7 ? 'selected' : '' }}>1 Week Before (Default)</option>
            <option value="30" {{ old('notice_days', $currentNoticeDays) == 30 ? 'selected' : '' }}>1 Month Before</option>
            <option value="1" {{ old('notice_days', $currentNoticeDays) == 1 ? 'selected' : '' }}>1 Day Before</option>
          </select>
          @error('notice_days')
            <span class="error-message">{{ $message }}</span>
          @enderror
        </div>
      </div>

      <!-- Project Assignment -->
      <div class="form-group">
        <label class="form-label">Assign Projects</label>
        <p class="form-description">Select which projects this user can access</p>

        @error('projects')
          <span class="error-message">{{ $message }}</span>
        @enderror

        <div class="projects-grid">
          @forelse($projects as $project)
          <label class="project-checkbox-card">
            <input
              type="checkbox"
              name="projects[]"
              value="{{ $project['id'] }}"
              {{ in_array($project['id'], old('projects', $assignedProjectIds)) ? 'checked' : '' }}
            >
            <div class="project-checkbox-content">
              <div class="project-checkbox-header">
                <span class="project-checkbox-icon">
                  <svg viewBox="0 0 24 24" style="width: 16px; height: 16px; stroke: currentColor; fill: none; stroke-width: 2;">
                    <path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/>
                  </svg>
                </span>
                <div>
                  <div class="project-checkbox-name">{{ $project['name'] ?? $project['project_name'] ?? $project['title'] ?? $project['label'] ?? 'Unknown Project' }}</div>
                  <div class="project-checkbox-id">ID: {{ $project['id'] }}</div>
                </div>
              </div>
              <div class="checkbox-indicator">
                <svg viewBox="0 0 24 24" style="width: 14px; height: 14px; stroke: currentColor; fill: none; stroke-width: 3;">
                  <polyline points="20 6 9 17 4 12"/>
                </svg>
              </div>
            </div>
          </label>
          @empty
            <p class="no-projects-message">No projects available</p>
          @endforelse
        </div>
      </div>

      <!-- Submit Button -->
      <div class="form-actions">
        <button type="submit" class="btn-submit">Update User</button>
        <a href="{{ route('admin.users.index') }}" class="btn-cancel">Cancel</a>
      </div>

    </form>

  </div>
</div>

@endsection

@section('styles')
<style>
.btn-back {
  padding: 9px 16px;
  background: #FFFFFF;
  color: #334155;
  border: 1px solid #CBD5E1;
  border-radius: 6px;
  font-size: 13px;
  font-weight: 600;
  text-decoration: none;
}

.btn-back:hover { background: #F1F5F9; }

.user-form { max-width: 780px; }
.form-group { margin-bottom: 22px; }
.form-group-row { display: flex; gap: 16px; margin-bottom: 22px; }
.flex-1 { flex: 1; }

.form-label {
  display: block;
  font-size: 13px;
  font-weight: 700;
  color: #0F172A;
  margin-bottom: 6px;
}

.form-description {
  font-size: 12px;
  color: #64748B;
  margin-bottom: 10px;
}

.form-input {
  width: 100%;
  padding: 10px 12px;
  border: 1px solid #CBD5E1;
  border-radius: 6px;
  font-family: 'Poppins', sans-serif;
  font-size: 13px;
  color: #0F172A;
  background: #FFFFFF;
  outline: none;
}

.form-input:focus { border-color: var(--primary-green); }
.form-input.is-invalid { border-color: #DC2626; }

.checkbox-label {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  padding: 12px 14px;
  border: 1px solid #CBD5E1;
  border-radius: 6px;
  cursor: pointer;
  background: #F8FAFC;
}

.checkbox-label input {
  margin-top: 3px;
  width: 16px;
  height: 16px;
}

.checkbox-text {
  display: flex;
  flex-direction: column;
  font-size: 13px;
  color: #0F172A;
}

.checkbox-text small {
  font-size: 12px;
  color: #64748B;
}

.password-preview-wrapper {
  display: flex;
  gap: 8px;
  align-items: center;
}

.password-preview-input {
  font-family: Consolas, monospace;
  font-weight: 600;
}

.btn-secondary-sm, .btn-copy-password {
  padding: 10px 14px;
  border-radius: 6px;
  font-family: 'Poppins', sans-serif;
  font-size: 12px;
  font-weight: 600;
  cursor: pointer;
  white-space: nowrap;
  border: 1px solid #CBD5E1;
  background: #F8FAFC;
  color: #0F172A;
}

.btn-copy-password {
  background: #0F172A;
  border-color: #0F172A;
  color: #FFFFFF;
}

.form-hint {
  display: block;
  margin-top: 6px;
  font-size: 12px;
  color: #64748B;
}

.error-message {
  display: block;
  margin-top: 5px;
  font-size: 12px;
  font-weight: 600;
  color: #DC2626;
}

.access-toggle {
  display: flex;
  gap: 12px;
  flex-wrap: wrap;
}

.radio-card {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 9px 14px;
  border: 1px solid #CBD5E1;
  border-radius: 6px;
  font-size: 13px;
  font-weight: 600;
  color: #0F172A;
  cursor: pointer;
  background: #FFFFFF;
}

.quick-select-days {
  display: flex;
  gap: 6px;
  margin-top: 8px;
  flex-wrap: wrap;
}

.btn-quick-day {
  padding: 5px 10px;
  border: 1px solid #CBD5E1;
  background: #F8FAFC;
  border-radius: 4px;
  font-family: 'Poppins', sans-serif;
  font-size: 11px;
  font-weight: 600;
  color: #334155;
  cursor: pointer;
}

.btn-quick-day:hover {
  border-color: var(--primary-green);
  color: var(--primary-green);
}

.projects-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(230px, 1fr));
  gap: 12px;
}

.project-checkbox-card { display: block; cursor: pointer; }
.project-checkbox-card input { display: none; }

.project-checkbox-content {
  padding: 12px 14px;
  border: 1px solid #CBD5E1;
  border-radius: 6px;
  background: #FFFFFF;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
}

.project-checkbox-card input:checked + .project-checkbox-content {
  border-color: var(--primary-green);
  background: #F0FDF4;
}

.project-checkbox-header { display: flex; align-items: center; gap: 10px; }
.project-checkbox-icon { color: var(--primary-green); display: flex; }
.project-checkbox-name { font-size: 13px; font-weight: 700; color: #0F172A; }
.project-checkbox-id { font-size: 11px; color: #64748B; }

.checkbox-indicator {
  width: 22px;
  height: 22px;
  border-radius: 4px;
  border: 1px solid #CBD5E1;
  display: flex;
  align-items: center;
  justify-content: center;
  color: transparent;
}

.project-checkbox-card input:checked + .project-checkbox-content .checkbox-indicator {
  background: var(--primary-green);
  border-color: var(--primary-green);
  color: #FFFFFF;
}

.form-actions { display: flex; gap: 10px; padding-top: 8px; }

.btn-submit {
  padding: 10px 22px;
  background: var(--primary-green);
  color: #FFFFFF;
  border: none;
  border-radius: 6px;
  font-family: 'Poppins', sans-serif;
  font-size: 13px;
  font-weight: 600;
  cursor: pointer;
}

.btn-submit:hover { background: #025a34; }

.btn-cancel {
  padding: 10px 18px;
  background: #FFFFFF;
  color: #334155;
  border: 1px solid #CBD5E1;
  border-radius: 6px;
  font-size: 13px;
  font-weight: 600;
  text-decoration: none;
}
</style>
@endsection

@section('scripts')
<script>
function generateStrongPassword(length = 14) {
  const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789!@#$%';
  const arr = new Uint32Array(length);
  window.crypto.getRandomValues(arr);
  return Array.from(arr, n => chars[n % chars.length]).join('');
}

function togglePasswordPreview() {
  const checkbox = document.getElementById('reset_password');
  const box = document.getElementById('passwordPreviewBox');
  const input = document.getElementById('passwordPreview');

  if (checkbox.checked) {
    box.style.display = 'block';
    input.disabled = false;
    input.required = true;
    if (!input.value) {
      input.value = generateStrongPassword(14);
    }
  } else {
    box.style.display = 'none';
    input.disabled = true;
    input.required = false;
  }
}

function regenerateResetPassword() {
  document.getElementById('passwordPreview').value = generateStrongPassword(14);
}

function copyGeneratedPassword() {
  const pw = document.getElementById('passwordPreview').value;
  if (!pw) return;
  navigator.clipboard?.writeText(pw);
  const btn = document.getElementById('copyPasswordBtn');
  const orig = btn.textContent;
  btn.textContent = 'Copied!';
  setTimeout(() => btn.textContent = orig, 1800);
}

function toggleEditAccessFields() {
  const type = document.querySelector('input[name="access_type"]:checked')?.value || 'trial';
  const row = document.getElementById('editTrialFieldsRow');
  const trialInput = document.getElementById('trial_ends_at');
  if (type === 'permanent') {
    row.style.display = 'none';
    trialInput.disabled = true;
  } else {
    row.style.display = 'flex';
    trialInput.disabled = false;
  }
}

function addMonths(numMonths) {
  const trialEndsInput = document.getElementById('trial_ends_at');
  let currentDate = trialEndsInput.value ? new Date(trialEndsInput.value) : new Date();
  if (currentDate < new Date()) currentDate = new Date();
  currentDate.setMonth(currentDate.getMonth() + numMonths);
  const y = currentDate.getFullYear();
  const m = String(currentDate.getMonth() + 1).padStart(2, '0');
  const d = String(currentDate.getDate()).padStart(2, '0');
  trialEndsInput.value = `${y}-${m}-${d}`;
}

document.addEventListener('DOMContentLoaded', () => {
  togglePasswordPreview();
  toggleEditAccessFields();
});
</script>
@endsection
