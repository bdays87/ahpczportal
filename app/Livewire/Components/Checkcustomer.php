<?php

namespace App\Livewire\Components;

use App\Interfaces\icityInterface;
use App\Interfaces\icustomerInterface;
use App\Interfaces\iemploymentlocationInterface;
use App\Interfaces\iemploymentstatusInterface;
use App\Interfaces\inationalityInterface;
use App\Interfaces\iprofessionInterface;
use App\Interfaces\iprovinceInterface;
use App\Interfaces\iregistertypeInterface;
use App\Models\Customer;
use App\Models\Customerhistoricaldata;
use App\Models\Customerhistoricaldataprofession;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithFileUploads;
use Mary\Traits\Toast;

class Checkcustomer extends Component
{
    use Toast, WithFileUploads;

    // Step management
    public $currentStep = 1; // 1: valid cert question, 2: nationalID input, 3: customer found confirmation, 4: historical data capture, 5: update personal details

    // Step 1: Valid certificate question
    public $hasValidCertificate = null;

    // Step 2: National ID input
    public $nationalID;

    // Step 3: Customer found confirmation
    public $foundCustomer = null;

    // Step 4: Historical data capture
    public $captureHistoricalData = false;

    public $historicalName;

    public $historicalSurname;

    public $historicalGender;

    public $historicalNationalID;

    public $historicalDOB;

    public $historicalIdentityType;

    public $historicalIdentityNumber;

    public $historicalNationalityId;

    public $historicalAddress;

    public $historicalPlaceOfBirth;

    public $historicalPhone;

    public $historicalProfessions = []; // Array of profession data with registration numbers and certificates

    // Step 5: Update personal details (existing fields)
    public $profile = null;

    public $name;

    public $email;

    public $phone;

    public $surname;

    public $nationalid;

    public $previousname;

    public $dob;

    public $gender;

    public $maritalstatus;

    public $identitytype;

    public $identitynumber;

    public $nationality_id;

    public $employmentstatus_id;

    public $employmentlocation_id;

    public $province_id;

    public $city_id;

    public $customertype_id;

    public $address;

    public $placeofbirth;

    public $id;

    public $signup_type;

    public $registration_number;

    protected $customerrepo;

    protected $nationalityrepo;

    protected $provincerepo;

    protected $cityrepo;

    protected $employmentstatusrepo;

    protected $employmentlocationrepo;

    protected $professionrepo;

    protected $registertyperepo;

    public $modal = false;

    public $hasPendingApproval = false;

    public $pendingSubmissions = [];

    public $hasRejectedSubmission = false;

    public $rejectedSubmission = null;

    public $resubmitdocuments = []; // new files keyed by profession_id

    public $resubmitmodal = false;

    public function mount()
    {
        $user = Auth::user();

        if (! $user) {
            $this->error('You must be logged in to access this page.');

            return $this->redirect(route('login'));
        }

        try {
            // Check if user has pending historical data submissions
            $pendingSubmissions = Customerhistoricaldata::where('user_id', $user->id)
                ->where('status', 'PENDING')
                ->with('professions.profession')
                ->get();

            if ($pendingSubmissions->count() > 0) {
                $this->hasPendingApproval = true;
                $this->pendingSubmissions = $pendingSubmissions;

                return; // Don't show modal, show status message instead
            }

            // Check for rejected submissions — allow resubmit
            $rejectedSubmission = Customerhistoricaldata::where('user_id', $user->id)
                ->where('status', 'REJECTED')
                ->with('professions.profession')
                ->latest()
                ->first();

            if ($rejectedSubmission) {
                $this->hasRejectedSubmission = true;
                $this->rejectedSubmission    = $rejectedSubmission;

                return; // Show rejection notice with resubmit option
            }

            // Only show modal if user doesn't have customer linked
            if ($user->customer == null) {
                $this->modal = true;
                $this->currentStep = 1;
            } elseif ($user->customer?->customer && $user->customer->customer->profile_complete == 0) {
                $customer = $user->customer->customer;
                $this->modal = true;
                $this->currentStep = 5; // Go directly to update personal details
                $this->name = $user->name ?? '';
                $this->surname = $user->surname ?? '';
                $this->identitynumber = $customer->identificationnumber ?? '';
                $this->identitytype = $customer->identificationtype ?? '';
                $this->dob = $customer->dob ?? null;
                $this->gender = $customer->gender ?? '';
                $this->maritalstatus = $customer->maritalstatus ?? '';
                $this->previousname = $customer->previous_name ?? '';
                $this->nationality_id = $customer->nationality_id ?? null;
                $this->province_id = $customer->province_id ?? null;
                $this->city_id = $customer->city_id ?? null;
                $this->address = $customer->address ?? '';
                $this->placeofbirth = $customer->place_of_birth ?? '';
                $this->phone = $user->phone ?? '';
                $this->email = $user->email ?? '';
            }
        } catch (\Exception $e) {
            $this->error('An error occurred while loading your information. Please try again.');
        }
    }

    public function boot(
        icustomerInterface $customerrepo,
        iemploymentlocationInterface $employmentlocationrepo,
        inationalityInterface $nationalityrepo,
        iprovinceInterface $provincerepo,
        icityInterface $cityrepo,
        iemploymentstatusInterface $employmentstatusrepo,
        iprofessionInterface $professionrepo,
        iregistertypeInterface $registertyperepo
    ) {
        $this->customerrepo = $customerrepo;
        $this->employmentlocationrepo = $employmentlocationrepo;
        $this->nationalityrepo = $nationalityrepo;
        $this->provincerepo = $provincerepo;
        $this->cityrepo = $cityrepo;
        $this->employmentstatusrepo = $employmentstatusrepo;
        $this->professionrepo = $professionrepo;
        $this->registertyperepo = $registertyperepo;
    }

    // Populate historical data fields from authenticated user
    public function populateHistoricalDataFromUser()
    {
        $user = Auth::user();

        if (! $user) {
            $this->error('You must be logged in to continue.');

            return;
        }

        $this->historicalName = $user->name ?? '';
        $this->historicalSurname = $user->surname ?? '';
        $this->historicalPhone = $user->phone ?? '';
    }

    /** Leave without finishing, so the portal can be used for someone else or resumed later. */
    public function logout()
    {
        \Illuminate\Support\Facades\Auth::logout();
        session()->invalidate();
        session()->regenerateToken();

        return $this->redirect(route('login'), navigate: false);
    }

    /** Step back without losing the session; used by the Back button in the registration modal. */
    public function goBack(): void
    {
        $this->currentStep = match ((int) $this->currentStep) {
            5 => ((int) $this->hasValidCertificate === 0 ? 1 : 2),
            4, 3 => 2,
            default => 1,
        };
    }

    // Step 1: Handle valid certificate response
    public function setHasValidCertificate($value)
    {
        $this->hasValidCertificate = $value;
        if ($value == 1) {
            $this->currentStep = 2; // Move to National ID input
        } else {
            // When "No" is selected, skip profession capture and go directly to personal details
            // Populate from authenticated user
            $user = Auth::user();

            if (! $user) {
                $this->error('You must be logged in to continue.');

                return;
            }

            $this->name = $user->name ?? '';
            $this->surname = $user->surname ?? '';
            $this->phone = $user->phone ?? '';
            $this->email = $user->email ?? '';
            $this->currentStep = 5; // Move directly to update personal details (skip profession capture)
        }
    }

    // Step 2: Search customer by National ID
    public function searchCustomer()
    {
        $this->validate([
            'nationalID' => 'required',
        ]);

        $user = Auth::user();

        if (! $user) {
            $this->error('You must be logged in to search for a customer.');

            return;
        }

        try {
            $customer = Customer::where('identificationnumber', $this->nationalID)->first();

            if ($customer) {
                // Check if customer already has a customeruser record
                if ($customer->customeruser && $customer->customeruser->user_id != $user->id) {
                    $this->error('This customer is already linked to another user account.');

                    return;
                }

                $this->foundCustomer = $customer;
                $this->currentStep = 3; // Move to confirmation step
            } else {
                // Customer not found, go to historical data capture with professions
                // Populate historical data from authenticated user
                $this->populateHistoricalDataFromUser();
                $this->currentStep = 4;
                $this->captureHistoricalData = true;
                // Initialize with one empty profession
                $this->historicalProfessions = [
                    [
                        'profession_id' => null,
                        'tire_id' => null,
                        'registration_number' => '',
                        'registration_year' => '',
                        'practising_certificate_number' => '',
                        'registertype_id' => null,
                        'last_renewal_year' => '',
                        'last_renewal_year_cdp_points' => '',
                        'last_renewal_expire_date' => '',
                        'certificates' => $this->initializeDefaultCertificates(),
                        'descriptions' => $this->initializeDefaultDescriptions(),
                    ],
                ];
            }
        } catch (\Exception $e) {
            $this->error('An error occurred while searching for the customer. Please try again.');
        }
    }

    // Step 3: Confirm customer data
    public function confirmCustomer()
    {
        if (! $this->foundCustomer) {
            $this->error('Customer not found. Please search again.');

            return;
        }

        $user = Auth::user();

        if (! $user) {
            $this->error('You must be logged in to confirm customer details.');

            return;
        }

        try {
            // Create customeruser record if it doesn't exist
            if (! $this->foundCustomer->customeruser) {
                $this->foundCustomer->customeruser()->create([
                    'customer_id' => $this->foundCustomer->id,
                    'user_id' => $user->id,
                ]);
            }

            $this->success('Customer linked successfully. Please update your personal details.');
            $this->currentStep = 5; // Move to update personal details
            $this->loadCustomerData();
        } catch (\Exception $e) {
            $this->error('An error occurred while linking the customer. Please try again.');
        }
    }

    // Initialize default mandatory certificates for a profession
    private function initializeDefaultCertificates(): array
    {
        return [
            null, // Registration Certificate
            null, // Practising Certificate
        ];
    }

    // Initialize default certificate descriptions
    private function initializeDefaultDescriptions(): array
    {
        return [
            'Registration Certificate',
            'Practising Certificate',
        ];
    }

    // Step 4: Add historical profession
    public function addHistoricalProfession()
    {
        $this->historicalProfessions[] = [
            'profession_id' => null,
            'tire_id' => null,
            'registration_number' => '',
            'registration_year' => '',
            'practising_certificate_number' => '',
            'registertype_id' => null,
            'last_renewal_year' => '',
            'last_renewal_year_cdp_points' => '',
            'last_renewal_expire_date' => '',
            'certificates' => $this->initializeDefaultCertificates(),
            'descriptions' => $this->initializeDefaultDescriptions(),
        ];
    }

    // Auto-calculate last renewal expire date when last renewal year changes
    // Also load tiers when profession changes
    public function updatedHistoricalProfessions($value, $key)
    {
        // Check if last_renewal_year was updated
        // Key format: "historicalProfessions.0.last_renewal_year"
        if (str_ends_with($key, '.last_renewal_year') && ! empty($value)) {
            $parts = explode('.', $key);
            if (count($parts) >= 3) {
                $index = (int) $parts[1];
                // Calculate expire date as end of the renewal year (December 31st)
                if (isset($this->historicalProfessions[$index])) {
                    $this->historicalProfessions[$index]['last_renewal_expire_date'] = $value.'-12-31';
                }
            }
        }

        // Check if profession_id was updated
        // Key format: "historicalProfessions.0.profession_id"
        if (str_ends_with($key, '.profession_id')) {
            $parts = explode('.', $key);
            if (count($parts) >= 3) {
                $index = (int) $parts[1];
                // Reset tire_id when profession changes
                if (isset($this->historicalProfessions[$index])) {
                    $this->historicalProfessions[$index]['tire_id'] = null;
                }
            }
        }
    }

    // Get tiers for a profession
    public function getTiresForProfession($professionId)
    {
        if (! $professionId) {
            return [];
        }

        try {
            $tires = $this->professionrepo->gettires($professionId);

            if (! $tires) {
                return [];
            }

            return $tires->map(function ($professionTire) {
                return [
                    'id' => $professionTire->tire_id ?? null,
                    'name' => $professionTire->tire->name ?? 'Tire '.($professionTire->tire_id ?? 'N/A'),
                ];
            })->filter(fn ($tire) => $tire['id'] !== null)->toArray();
        } catch (\Exception $e) {
            return [];
        }
    }

    // Step 4: Remove historical profession
    public function removeHistoricalProfession($index)
    {
        unset($this->historicalProfessions[$index]);
        $this->historicalProfessions = array_values($this->historicalProfessions);
    }

    // Step 4: Add certificate to historical profession (for additional certificates beyond mandatory ones)
    public function addHistoricalCertificate($professionIndex)
    {
        if (! isset($this->historicalProfessions[$professionIndex])) {
            $this->error('Profession not found. Please try again.');

            return;
        }

        if (! isset($this->historicalProfessions[$professionIndex]['certificates'])) {
            $this->historicalProfessions[$professionIndex]['certificates'] = $this->initializeDefaultCertificates();
            $this->historicalProfessions[$professionIndex]['descriptions'] = $this->initializeDefaultDescriptions();
        }
        $this->historicalProfessions[$professionIndex]['certificates'][] = null;
        $this->historicalProfessions[$professionIndex]['descriptions'][] = '';
    }

    // Step 4: Remove certificate from historical profession (only for additional certificates, not mandatory ones)
    public function removeHistoricalCertificate($professionIndex, $certIndex)
    {
        // Prevent removal of mandatory certificates (index 0 and 1)
        if ($certIndex < 2) {
            return;
        }

        if (! isset($this->historicalProfessions[$professionIndex])) {
            $this->error('Profession not found. Please try again.');

            return;
        }

        if (! isset($this->historicalProfessions[$professionIndex]['certificates'][$certIndex])) {
            $this->error('Certificate not found. Please try again.');

            return;
        }

        unset($this->historicalProfessions[$professionIndex]['certificates'][$certIndex]);
        unset($this->historicalProfessions[$professionIndex]['descriptions'][$certIndex]);
        $this->historicalProfessions[$professionIndex]['certificates'] = array_values($this->historicalProfessions[$professionIndex]['certificates']);
        $this->historicalProfessions[$professionIndex]['descriptions'] = array_values($this->historicalProfessions[$professionIndex]['descriptions']);
    }

    // Step 4: Submit historical data
    public function openResubmitModal()
    {
        // Initialise empty file slots for each profession's documents
        $this->resubmitdocuments = [];
        foreach ($this->rejectedSubmission->professions as $profession) {
            $this->resubmitdocuments[$profession->id] = array_fill(0, $profession->documents->count() ?: 2, null);
        }
        $this->resubmitmodal = true;
    }

    public function deleteRejectedDocument($documentId)
    {
        $doc = \App\Models\Customerhistoricaldatadocument::find($documentId);
        if ($doc) {
            \Illuminate\Support\Facades\Storage::disk(config('filesystems.default'))->delete($doc->file);
            $doc->delete();
        }
        // Refresh
        $this->rejectedSubmission = \App\Models\Customerhistoricaldata::with('professions.profession', 'professions.documents')
            ->find($this->rejectedSubmission->id);
    }

    public function resubmitHistoricalData()
    {
        // Upload any new documents
        foreach ($this->resubmitdocuments as $professionId => $files) {
            $profession = \App\Models\Customerhistoricaldataprofession::find($professionId);
            if (! $profession) continue;

            foreach ($files as $index => $file) {
                if ($file) {
                    $path = $file->store(config('app.docs').'/historical-certificates', config('filesystems.default'));
                    $profession->documents()->create([
                        'file'        => $path,
                        'description' => $index === 0 ? 'Registration Certificate' : ($index === 1 ? 'Practising Certificate' : 'Additional Certificate'),
                    ]);
                }
            }
        }

        $historicalrepo = app(\App\Interfaces\icustomerhistoricaldataInterface::class);
        $response = $historicalrepo->resubmit($this->rejectedSubmission->id);

        if ($response['status'] === 'success') {
            $this->success($response['message']);
            $this->resubmitmodal        = false;
            $this->hasRejectedSubmission = false;
            $this->rejectedSubmission    = null;
            $this->resubmitdocuments     = [];
            $this->hasPendingApproval    = true;
        } else {
            $this->error($response['message']);
        }
    }

    public function submitHistoricalData()
    {
        $user = Auth::user();

        if (! $user) {
            $this->error('You must be logged in to submit historical data.');

            return;
        }

        $this->validate([
            'historicalName' => 'required',
            'historicalSurname' => 'required',
            'historicalGender' => 'required',
            'historicalDOB' => 'required|date',
            'historicalIdentityType' => 'required',
            'historicalIdentityNumber' => 'required',
            'historicalNationalityId' => 'required',
            'historicalAddress' => 'required',
            'historicalPlaceOfBirth' => 'required',
            'historicalPhone' => 'required',
            'historicalProfessions' => 'required|array|min:1',
            'historicalProfessions.*.certificates' => 'nullable|array',
            'historicalProfessions.*.certificates.*' => 'nullable|file|mimes:pdf|max:10240',
        ], [
            'historicalProfessions.required' => 'Please add at least one profession.',
            'historicalProfessions.min' => 'Please add at least one profession.',
            'historicalProfessions.*.certificates.*.file' => 'Each certificate must be a valid file.',
            'historicalProfessions.*.certificates.*.mimes' => 'Certificates must be PDF files only.',
            'historicalProfessions.*.certificates.*.max' => 'Certificate file must not exceed 10MB.',
        ], [
            'historicalName' => 'first name',
            'historicalDOB' => 'date of birth',
            'historicalIdentityType' => 'identity type',
            'historicalIdentityNumber' => 'identity number',
            'historicalNationalityId' => 'nationality',
            'historicalPlaceOfBirth' => 'place of birth',
            'historicalProfessions' => 'professions',
            'historicalProfessions.*.certificates.*' => 'certificate',
        ]);

        // Validate each profession
        foreach ($this->historicalProfessions as $index => $profession) {
            if (empty($profession['profession_id'] ?? null)) {
                $this->addError('historicalProfessions.'.$index.'.profession_id', 'Please select a profession.');

                return;
            }
            if (empty($profession['tire_id'] ?? null)) {
                $this->addError('historicalProfessions.'.$index.'.tire_id', 'Please select a tier for this profession.');

                return;
            }
            if (empty($profession['registration_number'] ?? '')) {
                $this->addError('historicalProfessions.'.$index.'.registration_number', 'Please enter registration number.');

                return;
            }
            // Validate mandatory certificates
            $certificates = $profession['certificates'] ?? [];
            
            // Filter out null/empty values
            $validCertificates = array_filter($certificates, fn($cert) => !empty($cert));
            
            if (count($validCertificates) < 2) {
                $this->addError('historicalProfessions.'.$index.'.certificates', 'Please attach both Registration Certificate and Practising Certificate.');

                return;
            }
            
            // Check if Registration Certificate (index 0) is attached
            if (empty($certificates[0] ?? null)) {
                $this->addError('historicalProfessions.'.$index.'.certificates.0', 'Registration Certificate is required.');

                return;
            }
            
            // Check if Practising Certificate (index 1) is attached
            if (empty($certificates[1] ?? null)) {
                $this->addError('historicalProfessions.'.$index.'.certificates.1', 'Practising Certificate is required.');

                return;
            }
        }

        try {
            // Create one historical data record with customer information
            $historicalData = Customerhistoricaldata::create([
                'user_id' => $user->id,
                'name' => $this->historicalName,
                'surname' => $this->historicalSurname,
                'gender' => $this->historicalGender,
                'identificationnumber' => $this->historicalIdentityNumber,
                'dob' => $this->historicalDOB,
                'identificationtype' => $this->historicalIdentityType,
                'nationality_id' => $this->historicalNationalityId,
                'address' => $this->historicalAddress,
                'placeofbirth' => $this->historicalPlaceOfBirth,
                'phone' => $this->historicalPhone,
                'status' => 'PENDING',
            ]);

            // Create profession records for each profession
            foreach ($this->historicalProfessions as $professionData) {
                // Store certificates
                $storedCertificates = [];
                foreach (($professionData['certificates'] ?? []) as $index => $certificate) {
                    if ($certificate) {
                        try {
                            $path = $certificate->store(config('app.docs').'/historical-certificates', config('filesystems.default'));
                            $storedCertificates[] = [
                                'file' => $path,
                                'description' => $professionData['descriptions'][$index] ?? 'Previous Certificate',
                            ];
                        } catch (\Exception $e) {
                            $this->error('Failed to upload certificate. Please try again.');

                            return;
                        }
                    }
                }

                // Auto-calculate last_renewal_expire_date if last_renewal_year is provided but expire date is not
                $lastRenewalExpireDate = $professionData['last_renewal_expire_date'] ?? null;
                if (empty($lastRenewalExpireDate) && ! empty($professionData['last_renewal_year'] ?? null)) {
                    $lastRenewalExpireDate = $professionData['last_renewal_year'].'-12-31';
                }

                // Create profession record
                $historicalProfession = Customerhistoricaldataprofession::create([
                    'customerhistoricaldata_id' => $historicalData->id,
                    'profession_id' => $professionData['profession_id'] ?? null,
                    'tire_id' => $professionData['tire_id'] ?? null,
                    'registrationnumber' => $professionData['registration_number'] ?? '',
                    'registrationyear' => $professionData['registration_year'] ?? null,
                    'practisingcertificatenumber' => $professionData['practising_certificate_number'] ?? '',
                    'registertype_id' => $professionData['registertype_id'] ?? null,
                    'last_renewal_year' => $professionData['last_renewal_year'] ?? null,
                    'last_renewal_year_cdp_points' => $professionData['last_renewal_year_cdp_points'] ?? null,
                    'last_renewal_expire_date' => $lastRenewalExpireDate,
                ]);

                // Attach documents to the profession record
                foreach ($storedCertificates as $cert) {
                    $historicalProfession->documents()->create($cert);
                }
            }

            $this->success('Historical data submitted successfully. Please wait for admin approval.');
            $this->modal = false;

            return $this->redirect(route('dashboard'));
        } catch (\Exception $e) {
            $this->error('Failed to submit historical data. Please check all fields and try again.');
        }
    }

    // Step 5: Update personal details (existing register method)
    public function register()
    {
        $user = Auth::user();

        if (! $user) {
            $this->error('You must be logged in to register.');

            return;
        }

        $this->validate([
            'name' => 'required',
            'surname' => 'required',
            'nationality_id' => 'required',
            'address' => 'required',
            'placeofbirth' => 'required',
            'identitynumber' => 'required',
            'identitytype' => 'required',
            'dob' => 'required|date',
            'gender' => 'required',
            'maritalstatus' => 'required',
        ]);

        if ($this->nationality_id == 230) { // Zimbabwe
            $this->validate([
                'province_id' => 'required',
                'city_id' => 'required',
            ], [
                'province_id.required' => 'Please select your province.',
                'city_id.required' => 'Please select your city.',
            ]);
            if ($this->identitytype == 'NATIONAL_ID') {
                $result = preg_match('/[0-9]{8,9}[a-z,A-Z][0-9]{2}/i', $this->identitynumber);
                if ($result == 0) {
                    $this->addError('identitynumber', 'Required format 00000000L00');

                    return;
                }
            }
        }

        $startedAt = microtime(true);
        try {
            $customer = $user->customer?->customer ?? null;

            if (! $customer) {
                if ($this->profile) {
                    $this->validate([
                        'profile' => 'required|image|mimes:jpeg,png,jpg,gif|max:2048',
                    ]);
                    try {
                        $this->profile = $this->profile->store(config('app.docs').'/customers', config('filesystems.default'));
                    } catch (\Exception $e) {
                        $this->error('Failed to upload profile picture. Please try again.');

                        return;
                    }
                }
                // Build data array without signup_type (it's not a database field)
                $registerData = [
                    'name' => $this->name ?? '',
                    'surname' => $this->surname ?? '',
                    'nationality_id' => $this->nationality_id ?? null,
                    'province_id' => $this->province_id ?? null,
                    'city_id' => $this->city_id ?? null,
                    'address' => $this->address ?? '',
                    'email' => $this->email ?? '',
                    'phone' => $this->phone ?? '',
                    'place_of_birth' => $this->placeofbirth ?? '',
                    'identificationnumber' => $this->identitynumber ?? '',
                    'identificationtype' => $this->identitytype ?? '',
                    'dob' => $this->dob ?? null,
                    'gender' => $this->gender ?? '',
                    'maritalstatus' => $this->maritalstatus ?? '',
                    'previous_name' => $this->previousname ?? null,
                    'profile' => $this->profile ?? null,
                ];

                // Only add signup_type if it's set and needed for the logic
                if (isset($this->signup_type) && $this->signup_type !== null) {
                    $registerData['signup_type'] = $this->signup_type;
                }

                $response = $this->customerrepo->register($registerData);
            } else {
                $response = $this->customerrepo->update($customer->id, [
                    'name' => $this->name ?? '',
                    'surname' => $this->surname ?? '',
                    'email' => $this->email ?? '',
                    'phone' => $this->phone ?? '',
                    'nationality_id' => $this->nationality_id ?? null,
                    'province_id' => $this->province_id ?? null,
                    'city_id' => $this->city_id ?? null,
                    'address' => $this->address ?? '',
                    'place_of_birth' => $this->placeofbirth ?? '',
                    'identificationnumber' => $this->identitynumber ?? '',
                    'identificationtype' => $this->identitytype ?? '',
                    'dob' => $this->dob ?? null,
                    'gender' => $this->gender ?? '',
                    'maritalstatus' => $this->maritalstatus ?? '',
                    'previous_name' => $this->previousname ?? null,
                    'profile' => $this->profile ?? null,
                ]);
            }

            \Illuminate\Support\Facades\Log::info('Customer registration saved in '.round((microtime(true) - $startedAt) * 1000).' ms', ['user' => $user->id, 'status' => $response['status'] ?? null]);

            if (isset($response['status']) && $response['status'] == 'success') {
                $this->modal = false;
                $this->success($response['message'] ?? 'Registration completed successfully.');

                return $this->redirect(route('dashboard'));
            } else {
                $this->error($response['message'] ?? 'An error occurred during registration. Please try again.');
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Customer registration failed: '.$e->getMessage(), ['user' => $user->id, 'ms' => round((microtime(true) - $startedAt) * 1000)]);
            $this->error('An error occurred while processing your registration. Please try again.');
        }
    }

    public function loadCustomerData()
    {
        if (! $this->foundCustomer) {
            return;
        }

        $user = Auth::user();

        if (! $user) {
            $this->error('You must be logged in to load customer data.');

            return;
        }

        try {
            $customer = $this->foundCustomer;
            $this->name = $user->name ?? '';
            $this->surname = $user->surname ?? '';
            $this->identitynumber = $customer->identificationnumber ?? '';
            $this->identitytype = $customer->identificationtype ?? '';
            $this->dob = $customer->dob ?? null;
            $this->gender = $customer->gender ?? '';
            $this->maritalstatus = $customer->maritalstatus ?? '';
            $this->previousname = $customer->previous_name ?? null;
            $this->nationality_id = $customer->nationality_id ?? null;
            $this->province_id = $customer->province_id ?? null;
            $this->city_id = $customer->city_id ?? null;
            $this->address = $customer->address ?? '';
            $this->placeofbirth = $customer->place_of_birth ?? '';
            $this->phone = $user->phone ?? '';
            $this->email = $user->email ?? '';
        } catch (\Exception $e) {
            $this->error('An error occurred while loading customer data. Please try again.');
        }
    }

    public function getnationalities()
    {
        try {
            return \App\Support\Lookups::nationalities();
        } catch (\Exception $e) {
            return collect();
        }
    }

    public function getemploymentlocations()
    {
        try {
            return $this->employmentlocationrepo?->getAll() ?? collect();
        } catch (\Exception $e) {
            return collect();
        }
    }


    /** A different province means the old city no longer applies. */
    public function updatedProvinceId(): void
    {
        $this->city_id = null;
    }
    public function getprovinces()
    {
        try {
            return \App\Support\Lookups::provinces();
        } catch (\Exception $e) {
            return collect();
        }
    }

    public function getcities()
    {
        try {
            return \App\Support\Lookups::cities($this->province_id);
        } catch (\Exception $e) {
            return collect();
        }
    }

    public function getemploymentstatuses()
    {
        try {
            return $this->employmentstatusrepo?->getAll() ?? collect();
        } catch (\Exception $e) {
            return collect();
        }
    }

    public function getprofessions()
    {
        try {
            return $this->professionrepo?->getAll(null, null) ?? collect();
        } catch (\Exception $e) {
            return collect();
        }
    }

    public function getregistertypes()
    {
        try {
            return $this->registertyperepo?->getAll() ?? collect();
        } catch (\Exception $e) {
            return collect();
        }
    }

    public function render()
    {
        // Only the historical-data step (4) shows these lists; loading them on every click made each step slow.
        $historical = (int) $this->currentStep === 4;

        return view('livewire.components.checkcustomer', [
            'nationalities' => $historical ? $this->getnationalities() : collect(),
            'provinces' => collect(),
            'cities' => collect(),
            'employmentstatuses' => collect(),
            'employmentlocations' => collect(),
            'professions' => $historical ? \Illuminate\Support\Facades\Cache::remember('checkcustomer.professions', 300, fn () => $this->getprofessions()) : collect(),
            'registertypes' => $historical ? \Illuminate\Support\Facades\Cache::remember('checkcustomer.registertypes', 300, fn () => $this->getregistertypes()) : collect(),
        ]);
    }
}
