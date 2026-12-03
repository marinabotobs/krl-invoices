@extends('workspace.settings-layout')

@section('title', 'Επεξεργασία ' . $company->name)

@section('content_header')
    <h1>Επεξεργασία εταιρείας: {{ $company->name }}</h1>
@stop

@section('content')
    <div class="row">
        <div class="col-md-8">
            <div class="card">
                <form action="{{ route('admin.companies.update', $company) }}" method="POST">
                    @csrf
                    @method('PUT')
                    <div class="card-body">
                        <div class="form-group">
                            <label for="name">Επωνυμία εταιρείας <span class="text-danger">*</span></label>
                            <input type="text" class="form-control @error('name') is-invalid @enderror"
                                   id="name" name="name" value="{{ old('name', $company->name) }}" required>
                            @error('name')
                                <span class="invalid-feedback">{{ $message }}</span>
                            @enderror
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="email">Email εταιρείας</label>
                                    <input type="email" class="form-control @error('email') is-invalid @enderror"
                                           id="email" name="email" value="{{ old('email', $company->email) }}">
                                    @error('email')
                                        <span class="invalid-feedback">{{ $message }}</span>
                                    @enderror
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="phone">Τηλέφωνο</label>
                                    <input type="text" class="form-control @error('phone') is-invalid @enderror"
                                           id="phone" name="phone" value="{{ old('phone', $company->phone) }}">
                                    @error('phone')
                                        <span class="invalid-feedback">{{ $message }}</span>
                                    @enderror
                                </div>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="address">Διεύθυνση</label>
                            <textarea class="form-control @error('address') is-invalid @enderror"
                                      id="address" name="address" rows="3">{{ old('address', $company->address) }}</textarea>
                            @error('address')
                                <span class="invalid-feedback">{{ $message }}</span>
                            @enderror
                        </div>

                        <div class="form-group">
                            <label for="vat_number">ΑΦΜ</label>
                            <input type="text" class="form-control @error('vat_number') is-invalid @enderror"
                                   id="vat_number" name="vat_number" value="{{ old('vat_number', $company->vat_number) }}">
                            @error('vat_number')
                                <span class="invalid-feedback">{{ $message }}</span>
                            @enderror
                        </div>

                        @if($company->isAccountingOffice())
                            <fieldset class="border rounded p-3 mb-4">
                                <legend class="w-auto px-2 h5">Όρια λογιστικού γραφείου</legend>
                                <p class="text-muted">Χειροκίνητη συμφωνία χρήσης. Δεν δημιουργεί συνδρομή και δεν αλλάζει χρεώσεις.</p>
                                <div class="form-group">
                                    <label for="accounting_client_limit_override">Όριο πελατών γραφείου</label>
                                    <input type="number" step="1" min="0" max="1000000000"
                                           id="accounting_client_limit_override" name="accounting_client_limit_override"
                                           aria-describedby="accounting-client-limit-help"
                                           class="form-control @error('accounting_client_limit_override') is-invalid @enderror"
                                           value="{{ old('accounting_client_limit_override', $company->accounting_client_limit_override) }}">
                                    <small id="accounting-client-limit-help" class="form-text text-muted">Κενό: όριο ενεργού πακέτου, αν υπάρχει. 0: δεν επιτρέπεται η προσθήκη άλλων πελατών. Οι υπάρχοντες παραμένουν διαθέσιμοι.</small>
                                    @error('accounting_client_limit_override')<span class="invalid-feedback">{{ $message }}</span>@enderror
                                </div>
                                <div class="form-group">
                                    <label for="accounting_invoice_limit_override">Μηνιαίο όριο παραστατικών</label>
                                    <input type="number" step="1" min="1" max="1000000000"
                                           id="accounting_invoice_limit_override" name="accounting_invoice_limit_override"
                                           aria-describedby="accounting-invoice-limit-help"
                                           class="form-control @error('accounting_invoice_limit_override') is-invalid @enderror"
                                           value="{{ old('accounting_invoice_limit_override', $company->accounting_invoice_limit_override) }}">
                                    <small id="accounting-invoice-limit-help" class="form-text text-muted">Θετικός αριθμός: χειροκίνητο όριο για όλο το γραφείο. Κενό: ισχύουν οι κανόνες του πακέτου ή της δοκιμής.</small>
                                    @error('accounting_invoice_limit_override')<span class="invalid-feedback">{{ $message }}</span>@enderror
                                </div>
                                <div class="form-group mb-0">
                                    <label for="accounting_contract_reference">Εσωτερική αναφορά συμφωνίας (προαιρετικό)</label>
                                    <input type="text" maxlength="160" id="accounting_contract_reference" name="accounting_contract_reference"
                                           class="form-control @error('accounting_contract_reference') is-invalid @enderror"
                                           value="{{ old('accounting_contract_reference', $company->accounting_contract_reference) }}">
                                    @error('accounting_contract_reference')<span class="invalid-feedback">{{ $message }}</span>@enderror
                                </div>
                            </fieldset>
                        @endif
                        <div class="form-group">
                            <div class="custom-control custom-switch">
                                <input type="hidden" name="is_active" value="0">
                                <input type="checkbox" class="custom-control-input" id="is_active"
                                       name="is_active" value="1" {{ $company->is_active ? 'checked' : '' }}>
                                <label class="custom-control-label" for="is_active">Η εταιρεία είναι ενεργή</label>
                            </div>
                        </div>
                    </div>
                    <div class="card-footer">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save mr-2"></i> Αποθήκευση αλλαγών
                        </button>
                        <a href="{{ route('admin.companies.index') }}" class="btn btn-default">Ακύρωση</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
@stop
