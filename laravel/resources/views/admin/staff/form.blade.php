@extends('layouts.admin.app')

@section('content')
@php $editing = $staff !== null; @endphp
<nav aria-label="breadcrumb" class="admin-breadcrumb">
	<ol class="breadcrumb mb-0">
		<li class="breadcrumb-item"><a href="{{ url('admin/admin') }}">Nhân viên</a></li>
		<li class="breadcrumb-item active">{{ $editing ? 'Sửa thông tin thành viên' : 'Thêm quản trị viên' }}</li>
	</ol>
</nav>
<div class="admin-page-header">
	<h1 class="admin-page-title">{{ $editing ? 'Sửa thông tin thành viên' : 'Thêm quản trị viên' }}</h1>
</div>
@if (session('message_fail'))
	<div class="alert alert-danger" role="alert">{{ session('message_fail') }}</div>
@endif
<form method="post" action="{{ url($editing ? 'admin/admin/edit/' . $staff->id : 'admin/admin/add') }}" class="adm-form" id="staffForm" novalidate>
	@csrf
	<div class="admin-card"><div class="admin-card-body">
	<div class="mb-3">
		<label class="form-label" for="name">Họ tên</label>
		<input class="form-control" id="name" name="name" maxlength="100" value="{{ old('name', $staff->name ?? '') }}" required>
	</div>
	<div class="mb-3">
		<label class="form-label" for="email">Email</label>
		<input class="form-control" id="email" type="email" name="email" maxlength="100" value="{{ old('email', $staff->email ?? '') }}" required>
	</div>
	@if ($editing)
		<p class="text-warning">* Nếu thay đổi mật khẩu thì mới nhập vào ô dưới đây</p>
	@endif
	<div class="mb-2">
		<label class="form-label" for="password">Mật khẩu</label>
		<input class="form-control" id="password" type="password" name="password" autocomplete="new-password" placeholder="{{ $editing ? 'Bỏ trống nếu không đổi' : 'Nhập mật khẩu' }}" @if(!$editing) required @endif aria-describedby="staffPasswordRules staffPasswordError">
		<div id="staffPasswordRules" class="form-text">Tối thiểu 8 ký tự, có ít nhất 1 chữ cái và 1 chữ số.</div>
		<div id="staffPasswordError" class="invalid-feedback"></div>
	</div>
	<div class="mb-3">
		<label class="form-label" for="re_password">Nhập lại mật khẩu</label>
		<input class="form-control" id="re_password" type="password" name="re_password" autocomplete="new-password" @if(!$editing) required @endif aria-describedby="staffRePasswordError">
		<div id="staffRePasswordError" class="invalid-feedback"></div>
	</div>
	<div class="mb-3">
		<label class="form-label" for="level">Phân quyền</label>
		<select class="form-select" id="level" name="level" required>
			<option value="">--- CHỌN ---</option>
			@if ((int) auth('admin')->user()->level === \App\Models\Admin::ROLE_ADMIN)
				<option value="0" @selected((string) old('level', $staff->level ?? '') === '0')>Admin</option>
			@endif
			<option value="1" @selected((string) old('level', $staff->level ?? '') === '1')>Mod</option>
			<option value="2" @selected((string) old('level', $staff->level ?? '') === '2')>User</option>
		</select>
	</div>
	</div></div>
	<div class="d-flex flex-wrap gap-2 mb-4">
		<button class="btn btn-primary" type="submit">{{ $editing ? 'Lưu thay đổi' : 'Thêm mới' }}</button>
		<a class="btn btn-outline-secondary" href="{{ url('admin/admin') }}">Hủy bỏ</a>
	</div>
</form>
@endsection

@section('scripts')
<script>
(function () {
	var form = document.getElementById('staffForm');
	if (!form) return;
	var editing = @json($editing);
	var pwd = document.getElementById('password');
	var rep = document.getElementById('re_password');
	var pwdErr = document.getElementById('staffPasswordError');
	var repErr = document.getElementById('staffRePasswordError');

	function strengthMessage(value) {
		if (!value) {
			return editing ? '' : 'Vui lòng nhập mật khẩu.';
		}
		if (value.length < 8) {
			return 'Mật khẩu phải có ít nhất 8 ký tự.';
		}
		if (!/[A-Za-zÀ-ỹ]/.test(value)) {
			return 'Mật khẩu phải có ít nhất 1 chữ cái.';
		}
		if (!/\d/.test(value)) {
			return 'Mật khẩu phải có ít nhất 1 chữ số.';
		}
		return '';
	}

	function setFieldError(input, feedback, message) {
		if (!input || !feedback) return;
		if (message) {
			input.classList.add('is-invalid');
			feedback.textContent = message;
		} else {
			input.classList.remove('is-invalid');
			feedback.textContent = '';
		}
	}

	function validatePasswords() {
		var p = pwd ? pwd.value : '';
		var r = rep ? rep.value : '';
		var needPwd = !editing || p !== '';
		var pMsg = needPwd ? strengthMessage(p) : '';
		var rMsg = '';
		if (needPwd && !pMsg && p !== r) {
			rMsg = 'Mật khẩu nhập lại không khớp.';
		}
		setFieldError(pwd, pwdErr, pMsg);
		setFieldError(rep, repErr, rMsg);
		return !pMsg && !rMsg;
	}

	[pwd, rep].forEach(function (el) {
		if (el) {
			el.addEventListener('input', validatePasswords);
			el.addEventListener('blur', validatePasswords);
		}
	});

	form.addEventListener('submit', function (e) {
		var name = document.getElementById('name');
		var email = document.getElementById('email');
		var level = document.getElementById('level');
		var ok = validatePasswords();
		if (!name || !name.value.trim()) {
			ok = false;
			name.classList.add('is-invalid');
		}
		if (!email || !email.value.trim()) {
			ok = false;
			email.classList.add('is-invalid');
		}
		if (!level || !level.value) {
			ok = false;
			level.classList.add('is-invalid');
		}
		if (!ok) {
			e.preventDefault();
			if (pwdErr && pwdErr.textContent && pwd) {
				pwd.focus();
			} else if (repErr && repErr.textContent && rep) {
				rep.focus();
			}
		}
	});
})();
</script>
@endsection