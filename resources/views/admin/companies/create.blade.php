@extends('workspace.settings-layout')

@section('title', 'Δημιουργία εταιρείας')

@section('content_header')
    <h1>Δημιουργία εταιρείας</h1>
@stop

@section('content')
    <div class="row">
        <div class="col-md-8">
            <div class="card">
                <form action="{{ route('admin.companies.store') }}" method="POST">
                    @csrf
                    <div class="card-body">
                        <h5 class="mb-3">Στοιχεία εταιρείας</h5>

                        <div class="form-group">
                            <label for="name">Επωνυμία εταιρείας <span class="text-danger">*</span></label>
                            <input type="text" class="form-control @error('name') is-invalid @enderror"
                                   id="name" name="name" value="{{ old('name') }}" required>
                            @error('name')
                                <span class="invalid-feedback">{{ $message }}</span>
                            @enderror
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="email">Email εταιρείας</label>
                                    <input type="email" class="form-control @error('email') is-invalid @enderror"
                                           id="email" name="email" value="{{ old('email') }}">
                                    @error('email')
                                        <span class="invalid-feedback">{{ $message }}</span>
                                    @enderror
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="phone">Τηλέφωνο</label>
                                    <input type="text" class="form-control @error('phone') is-invalid @enderror"
                                           id="phone" name="phone" value="{{ old('phone') }}">
                                    @error('phone')
                                        <span class="invalid-feedback">{{ $message }}</span>
                                    @enderror
                                </div>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="address">Διεύθυνση</label>
                            <textarea class="form-control @error('address') is-invalid @enderror"
                                      id="address" name="address" rows="2">{{ old('address') }}</textarea>
                            @error('address')
                                <span class="invalid-feedback">{{ $message }}</span>
                            @enderror
                        </div>

                        <div class="form-group">
                            <label for="vat_number">ΑΦΜ</label>
                            <input type="text" class="form-control @error('vat_number') is-invalid @enderror"
                                   id="vat_number" name="vat_number" value="{{ old('vat_number') }}">
                            @error('vat_number')
                                <span class="invalid-feedback">{{ $message }}</span>
                            @enderror
                        </div>

                        <hr>
                        <h5 class="mb-3">Λογαριασμός ιδιοκτήτη</h5>
                        <p class="text-muted">Δημιουργήστε τον αρχικό λογαριασμό ιδιοκτήτη για αυτή την εταιρεία.</p>

                        <div class="form-group">
                            <label for="owner_name">Ονοματεπώνυμο ιδιοκτήτη <span class="text-danger">*</span></label>
                            <input type="text" class="form-control @error('owner_name') is-invalid @enderror"
                                   id="owner_name" name="owner_name" value="{{ old('owner_name') }}" required>
                            @error('owner_name')
                                <span class="invalid-feedback">{{ $message }}</span>
                            @enderror
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="owner_email">Email ιδιοκτήτη <span class="text-danger">*</span></label>
                                    <input type="email" class="form-control @error('owner_email') is-invalid @enderror"
                                           id="owner_email" name="owner_email" value="{{ old('owner_email') }}" required>
                                    @error('owner_email')
                                        <span class="invalid-feedback">{{ $message }}</span>
                                    @enderror
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="owner_password">Κωδικός πρόσβασης ιδιοκτήτη <span class="text-danger">*</span></label>
                                    <input type="password" class="form-control @error('owner_password') is-invalid @enderror"
                                           id="owner_password" name="owner_password" required>
                                    @error('owner_password')
                                        <span class="invalid-feedback">{{ $message }}</span>
                                    @enderror
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="card-footer">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save mr-2"></i> Δημιουργία εταιρείας
                        </button>
                        <a href="{{ route('admin.companies.index') }}" class="btn btn-default">Ακύρωση</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
@stop
