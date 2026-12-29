@extends('admin.layouts.app')

@section('title', 'User Management')

@section('content')

<!-- Top Bar -->
<div class="top-bar">
  <div class="page-title">
    <h2>User Management</h2>
    <p class="page-subtitle">Manage user accounts, subscription period, and project access</p>
  </div>
  <div class="top-actions">
    <form method="GET" action="{{ route('admin.users.index') }}" class="search-form">
      <input
        type="text"
        name="q"
        value="{{ $search ?? '' }}"
        placeholder="Search name or email..."
        class="search-input"
      >
      <button type="submit" class="btn-search">Search</button>
      @if(!empty($search))
        <a href="{{ route('admin.users.index') }}" class="btn-clear">Reset</a>
      @endif
    </form>
    <a href="{{ route('admin.users.create') }}" class="btn-add-user">
      <svg viewBox="0 0 24 24" style="width: 16px; height: 16px; stroke: currentColor; fill: none; stroke-width: 2.5;">
        <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/>
        <circle cx="9" cy="7" r="4"/>
        <line x1="19" y1="8" x2="19" y2="14"/>
        <line x1="22" y1="11" x2="16" y2="11"/>
      </svg>
      Add New User
    </a>
  </div>
</div>

<!-- Success Messages -->
@if(session('success'))
<div class="alert alert-success">
  <div class="alert-icon">
    <svg viewBox="0 0 24 24" style="width: 18px; height: 18px; stroke: currentColor; fill: none; stroke-width: 2.5;">
      <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
      <polyline points="22 4 12 14.01 9 11.01"/>
    </svg>
  </div>
  <div class="alert-body">
    <strong>{{ session('success') }}</strong>
    @if(session('generated_password'))
    <div class="password-box">
      <p class="password-label">Simpan kredensial ini sekarang — password hanya ditampilkan sekali.</p>
      <div class="password-row">
        <span><strong>Email:</strong> <code>{{ session('user_email') }}</code></span>
        <span><strong>Password:</strong> <code id="flashPassword">{{ session('generated_password') }}</code></span>
        <button type="button" class="btn-copy-inline" onclick="copyFlashCreds(this)">Copy</button>
      </div>
    </div>
    @endif
  </div>
</div>
@endif

<!-- Users Section -->
<div class="section">
  <div class="section-header">
    <h3 class="section-title">All Users</h3>
    <span class="item-count">{{ $users->total() }} users</span>
  </div>
  <div class="section-body" style="padding: 0;">

    @if($users->count() > 0)
    <div class="users-table-wrapper">
      <table class="users-table">
        <thead>
          <tr>
            <th>Username</th>
            <th>Email</th>
            <th>Assigned Projects</th>
            <th>Access Status</th>
            <th>Created</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          @foreach($users as $user)
          <tr>
            <td>
              <div class="user-name-cell">
                <div class="user-avatar-small">{{ strtoupper(substr($user->name, 0, 1)) }}</div>
                <span class="user-name">{{ $user->name }}</span>
              </div>
            </td>
            <td class="email-cell">{{ $user->email }}</td>
            <td>
              <div class="project-badges">
                @forelse($user->projectAssignments as $assignment)
                  <span class="project-badge-small">ID: {{ $assignment->project_id }}</span>
                @empty
                  <span class="no-projects">No projects</span>
                @endforelse
              </div>
            </td>
            <td>
              <div class="trial-status">
                @if($user->trial_ends_at)
                  @php $remaining = $user->trialRemainingDays(); @endphp
                  @if($remaining > 0)
                    <span class="trial-badge {{ $remaining <= 3 ? 'trial-warning' : 'trial-active' }}" title="Expires {{ $user->trial_ends_at->format('d M Y') }}">
                      {{ $remaining }} Days Left ({{ $user->trial_ends_at->format('d M Y') }})
                    </span>
                  @else
                    <span class="trial-badge trial-expired">Expired</span>
                  @endif
                @else
                  <span class="trial-badge trial-permanent">Permanent</span>
                @endif
              </div>
            </td>
            <td class="date-cell">{{ $user->created_at->format('d M Y') }}</td>
            <td>
              <div class="action-buttons">
                <a href="{{ route('admin.users.edit', $user) }}" class="btn-action btn-edit" title="Edit User">
                  Edit
                </a>
                <form method="POST" action="{{ route('admin.users.destroy', $user) }}" class="delete-form" onsubmit="return confirm('Yakin ingin menghapus user {{ addslashes($user->name) }}?');">
                  @csrf
                  @method('DELETE')
                  <button type="submit" class="btn-action btn-delete" title="Delete User">
                    Delete
                  </button>
                </form>
              </div>
            </td>
          </tr>
          @endforeach
        </tbody>
      </table>
    </div>

    @if($users->hasPages())
    <div class="pagination-wrapper">
      {{ $users->links() }}
    </div>
    @endif

    @else
    <div class="empty-state">
      <h3 class="empty-title">No Users Found</h3>
      <p class="empty-text">{{ !empty($search) ? 'Tidak ada user yang cocok dengan pencarian.' : 'Click "Add New User" to create your first user account.' }}</p>
    </div>
    @endif

  </div>
</div>

@endsection

@section('styles')
<style>
.top-actions {
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
}

.search-form {
  display: flex;
  align-items: center;
  gap: 6px;
}

.search-input {
  padding: 9px 12px;
  border: 1px solid #CBD5E1;
  border-radius: 6px;
  font-family: 'Poppins', sans-serif;
  font-size: 13px;
  color: #0F172A;
  background: #FFFFFF;
  min-width: 220px;
  outline: none;
}

.search-input:focus {
  border-color: var(--primary-green);
}

.btn-search, .btn-clear {
  padding: 9px 14px;
  border-radius: 6px;
  font-family: 'Poppins', sans-serif;
  font-size: 13px;
  font-weight: 600;
  cursor: pointer;
  text-decoration: none;
  border: 1px solid #CBD5E1;
  background: #FFFFFF;
  color: #334155;
}

.btn-search:hover, .btn-clear:hover {
  background: #F1F5F9;
}

.btn-add-user {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 9px 16px;
  background: var(--primary-green);
  color: #fff;
  border-radius: 6px;
  font-size: 13px;
  font-weight: 600;
  text-decoration: none;
  transition: background 0.15s;
  white-space: nowrap;
}

.btn-add-user:hover {
  background: #025a34;
  color: #fff;
}

.alert {
  display: flex;
  align-items: flex-start;
  gap: 12px;
  padding: 14px 18px;
  border-radius: 6px;
  margin-bottom: 20px;
  font-size: 13px;
}

.alert-success {
  background: #ECFDF5;
  border: 1px solid #6EE7B7;
  color: #065F46;
}

.alert-icon {
  flex-shrink: 0;
  width: 28px;
  height: 28px;
  display: flex;
  align-items: center;
  justify-content: center;
  background: #D1FAE5;
  border-radius: 6px;
  color: #059669;
}

.alert-body {
  flex: 1;
}

.password-box {
  margin-top: 10px;
  padding: 12px 14px;
  background: #FFFBEB;
  border: 1px solid #FCD34D;
  border-radius: 6px;
}

.password-label {
  font-size: 11px;
  font-weight: 700;
  color: #92400E;
  margin: 0 0 6px;
  text-transform: uppercase;
  letter-spacing: 0.4px;
}

.password-row {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 14px;
  font-size: 13px;
  color: #0F172A;
}

.password-row code {
  background: #FFFFFF;
  border: 1px solid #E2E8F0;
  padding: 2px 8px;
  border-radius: 4px;
  font-family: Consolas, monospace;
  font-weight: 700;
}

.btn-copy-inline {
  padding: 4px 10px;
  background: #0F172A;
  color: #FFFFFF;
  border: none;
  border-radius: 4px;
  font-family: 'Poppins', sans-serif;
  font-size: 12px;
  font-weight: 600;
  cursor: pointer;
}

.users-table-wrapper {
  overflow-x: auto;
}

.users-table {
  width: 100%;
  border-collapse: collapse;
}

.users-table th {
  text-align: left;
  padding: 12px 18px;
  font-size: 11px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.5px;
  color: #64748B;
  background: #F8FAFC;
  border-bottom: 1px solid #E2E8F0;
}

.users-table td {
  padding: 14px 18px;
  font-size: 13px;
  color: #334155;
  border-bottom: 1px solid #F1F5F9;
  vertical-align: middle;
}

.users-table tr:hover td {
  background: #F8FAFC;
}

.user-name-cell {
  display: flex;
  align-items: center;
  gap: 10px;
}

.user-avatar-small {
  width: 32px;
  height: 32px;
  border-radius: 6px;
  background: var(--primary-green);
  color: #FFFFFF;
  font-weight: 700;
  font-size: 13px;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}

.user-name {
  font-weight: 600;
  color: #0F172A;
}

.email-cell {
  color: #475569;
}

.project-badges {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.project-badge-small {
  background: #E8F5EE;
  color: #038047;
  border: 1px solid #A7F3D0;
  padding: 2px 8px;
  border-radius: 4px;
  font-size: 11px;
  font-weight: 700;
}

.no-projects {
  font-size: 12px;
  color: #94A3B8;
}

.trial-badge {
  display: inline-block;
  padding: 3px 9px;
  border-radius: 4px;
  font-size: 11px;
  font-weight: 700;
}

.trial-active    { background: #E8F5EE; color: #038047; border: 1px solid #A7F3D0; }
.trial-warning   { background: #FEF3C7; color: #92400E; border: 1px solid #FCD34D; }
.trial-expired   { background: #FEE2E2; color: #991B1B; border: 1px solid #FCA5A5; }
.trial-permanent { background: #F1F5F9; color: #334155; border: 1px solid #CBD5E1; }

.date-cell {
  color: #64748B;
  font-size: 12px;
  white-space: nowrap;
}

.action-buttons {
  display: flex;
  align-items: center;
  gap: 6px;
}

.delete-form {
  margin: 0;
}

.btn-action {
  padding: 5px 12px;
  border-radius: 4px;
  font-family: 'Poppins', sans-serif;
  font-size: 12px;
  font-weight: 600;
  text-decoration: none;
  cursor: pointer;
  border: 1px solid transparent;
}

.btn-edit {
  background: #EFF6FF;
  color: #1D4ED8;
  border-color: #BFDBFE;
}

.btn-edit:hover {
  background: #DBEAFE;
}

.btn-delete {
  background: #FEF2F2;
  color: #DC2626;
  border-color: #FECACA;
}

.btn-delete:hover {
  background: #FEE2E2;
}

.pagination-wrapper {
  padding: 16px 20px;
  border-top: 1px solid #E2E8F0;
}

.empty-state {
  padding: 48px 20px;
  text-align: center;
  color: #64748B;
}

.empty-title {
  font-size: 16px;
  font-weight: 700;
  color: #0F172A;
  margin-bottom: 4px;
}

.empty-text {
  font-size: 13px;
}
</style>
@endsection

@section('scripts')
<script>
function copyFlashCreds(btn) {
  const pw = document.getElementById('flashPassword')?.textContent?.trim() || '';
  if (!pw) return;
  navigator.clipboard?.writeText(pw).then(() => {
    const old = btn.textContent;
    btn.textContent = 'Copied!';
    setTimeout(() => btn.textContent = old, 1800);
  });
}
</script>
@endsection
