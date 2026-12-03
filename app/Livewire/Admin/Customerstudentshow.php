<?php

namespace App\Livewire\Admin;

use App\Interfaces\icurrencyInterface;
use App\Interfaces\icustomerprofessionInterface;
use App\Interfaces\iqualificationcategoryInterface;
use App\Interfaces\iqualificationlevelInterface;
use App\Interfaces\istudentInterface;
use Barryvdh\DomPDF\Facade\Pdf;
use Livewire\Component;
use Livewire\WithFileUploads;
use Mary\Traits\Toast;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Illuminate\Support\Facades\Auth;

class Customerstudentshow extends Component
{
    use Toast,WithFileUploads;
    use \App\Livewire\Concerns\GeneratesRegnumbers;

    protected function generatable(): \Illuminate\Database\Eloquent\Builder
    {
        return \App\Models\Customerprofession::whereKey($this->customerprofession_id);
    }

    /** The page refreshes when the registration invoice is paid, so the certificate button can appear. */
    #[\Livewire\Attributes\On('invoicesettled')]
    public function paymentreceived() {}
    public $uuid;
    public  $breadcrumbs=[];
    public $qualificationmodal = false;
    public $id;
    public $customerprofession_id;
    public $institution;
    public $qualification;

    /** The institution and qualification chosen from the lists; 'other' means they are typed in. */
    public $institution_id = null;
    public $qualification_id = null;
    public $startyear;
    public $endyear;
    public $grade;
    public $qualificationlevel_id;
    public $uploadmodal = false;
    public $document_id;
    public $file;
    public $verified;

    public $placementmodal = false;
    public $placement_id;
    public $company;
    public $position;
    public $startdate;
    public $enddate;
    public $supervisorname;
    public $supervisorphone;
    public $supervisoremail;
    public $supervisorposition;
    public $is_supervisor_registered;
    public $regnumber;
    public $customer_id;
    protected $repo;
    protected $studentrepo;
    protected $qualificationlevelrepo;
    protected $currencyrepo;

    public function boot(icustomerprofessionInterface $repo,istudentInterface $studentrepo,iqualificationlevelInterface $qualificationlevelrepo,icurrencyInterface $currencyrepo){
        $this->repo = $repo;
        $this->studentrepo = $studentrepo;
        $this->qualificationlevelrepo = $qualificationlevelrepo;
        $this->currencyrepo = $currencyrepo;
    }
    public function mount($uuid){
        $this->uuid = $uuid;
        if(Auth::user()->accounttype_id == 1){ 
        $this->breadcrumbs = [
            [
                'label' => 'Dashboard',
                'icon' => 'o-home',
                'link' => route('dashboard'),
            ],
            [
                'label' => 'Customer',
                'icon' => 'o-home',
                'link' => route('customers.index'),
            ],
            [
                'label' => 'Customer Student'
            ],
        ];
        }else{
            $this->breadcrumbs = [
                [
                    'label' => 'Dashboard',
                    'icon' => 'o-home',
                    'link' => route('dashboard'),
                ],
                [
                    'label' => 'My Profession'
                ],
            ];
        }
    }
    public function getdata(){
        $data = $this->repo->getcustomerstudent($this->uuid);
  
        $this->customerprofession_id = $data['customerprofession']->id;
        return $data;
    }
    public function getcurrencies(){
        return $this->currencyrepo->getAll("active");
    }
    public function getqualificationlevels(){
        return $this->qualificationlevelrepo->getAll();
    }

    /** Institutions to choose from, with a way to type one that is not listed. */
    public function getinstitutionoptions(){
        return \App\Models\Institution::orderBy('name')->get(['id', 'name'])->map(fn ($i) => ['id' => (string) $i->id, 'name' => $i->name])
            ->push(['id' => 'other', 'name' => 'Other (not in the list)'])->values()->all();
    }

    /** The qualifications the chosen institution offers for this student's profession, or all of its qualifications if none are set for it. */
    public function getqualificationoptions(){
        if (! $this->institution_id || $this->institution_id === 'other') {
            return [['id' => 'other', 'name' => 'Other (not in the list)']];
        }
        $profession = \App\Models\Customerprofession::whereKey($this->customerprofession_id)->value('profession_id');
        $all = \App\Models\Qualification::where('institution_id', $this->institution_id)->orderBy('name')->get(['id', 'name', 'profession_id']);
        $own = $all->where('profession_id', $profession);

        return $own->isNotEmpty() || $all->isEmpty() ? $this->options($own) : $this->options($all);
    }

    private function options($list){
        return collect($list)->values()->map(fn ($q) => ['id' => (string) $q->id, 'name' => trim($q->name)])->push(['id' => 'other', 'name' => 'Other (not in the list)'])->values()->all();
    }

    /** A different institution means a different list of qualifications. */
    public function updatedInstitutionId(){
        $this->qualification_id = null;
        $this->qualification = null;
        $this->institution = $this->institution_id && $this->institution_id !== 'other' ? \App\Models\Institution::whereKey($this->institution_id)->value('name') : null;
    }

    public function updatedQualificationId(){
        $this->qualification = $this->qualification_id && $this->qualification_id !== 'other' ? \App\Models\Qualification::whereKey($this->qualification_id)->value('name') : null;
    }

    public function openqualification(){
        $this->reset(['institution', 'qualification', 'institution_id', 'qualification_id', 'qualificationlevel_id', 'startyear', 'endyear', 'grade', 'id']);
        $this->resetValidation();
        $this->qualificationmodal = true;
    }

    public function savequalification(){
        $this->validate([
            'institution'=>'required',
            'qualification'=>'required',
            'qualificationlevel_id'=>'required',
            'startyear'=>'required',
        ], ['institution.required' => 'Choose the institution, or pick "Other" and type it.', 'qualification.required' => 'Choose the qualification, or pick "Other" and type it.']);

        if($this->id){
            $this->updatequalification();
        }else{
            $this->createqualification();
        }

        $this->reset(['institution','qualification','institution_id','qualification_id','startyear','endyear','grade','id']);
   
    }
    public function createqualification(){
        $response = $this->studentrepo->createqualification([
            'customerprofession_id'=>$this->customerprofession_id,
            'institution'=>$this->institution,
            'qualification'=>$this->qualification,
            'qualificationlevel_id'=>$this->qualificationlevel_id,
            'startyear'=>$this->startyear,
            'endyear'=>$this->endyear,
            'grade'=>$this->grade,
        ]);
        if($response['status']=='success'){
            $this->qualificationmodal = false;
            $this->success('Qualification saved successfully.');
          
        }else{
            $this->error($response['message']);
        }

    }

    public function updatequalification(){
        $response = $this->studentrepo->updatequalification($this->id, [
            'institution'=>$this->institution,
            'qualification'=>$this->qualification,
            'qualificationlevel_id'=>$this->qualificationlevel_id,
            'startyear'=>$this->startyear,
            'endyear'=>$this->endyear,
            'grade'=>$this->grade,
        ]);
        if($response['status']=='success'){
            $this->qualificationmodal = false;
            $this->success('Qualification updated successfully.');
          
        }else{
            $this->error($response['message']);
        }

    }
    public function editqualification($id){
        $this->id = $id;
        $qualification = $this->studentrepo->getqualification($id);
        $this->institution = $qualification->institution;
        $this->qualification = $qualification->qualification;
        // Show the saved ones in the lists when they are there; otherwise as typed text under "Other"
        $institution = \App\Models\Institution::whereRaw('LOWER(name) = ?', [mb_strtolower(trim((string) $qualification->institution))])->first();
        $this->institution_id = $institution ? (string) $institution->id : 'other';
        $listed = $institution ? \App\Models\Qualification::where('institution_id', $institution->id)->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim((string) $qualification->qualification))])->first() : null;
        $this->qualification_id = $listed ? (string) $listed->id : 'other';
        $this->qualificationlevel_id = $qualification->qualificationlevel_id;
        $this->startyear = $qualification->startyear;
        $this->endyear = $qualification->endyear;
        $this->grade = $qualification->grade;
        $this->qualificationmodal = true;
    }

    public function deletequalification($id){
        $response = $this->studentrepo->deletequalification($id);
        if($response['status']=='success'){
            $this->success('Qualification deleted successfully.');
        }else{
            $this->error($response['message']);
        }
    }

    public function openuploadmodal($document_id){
        $this->document_id = $document_id;
        $this->uploadmodal = true;
    }
    public function uploadDocument(){
        $this->validate([
            'file'=>'required'
        ]);
        $path = $this->file->store('documents');
        $response = $this->repo->uploadDocument([ "document_id"=>$this->document_id,
        "file"=>$path,
        "verified"=>$this->verified,
        "customerprofession_id"=>$this->customerprofession_id]);
        if($response['status']=='success'){
            $this->success('Document uploaded successfully.');
        }else{
            $this->error($response['message']);
        }
        $this->reset(['file','verified']);
        $this->uploadmodal = false;
    }
    public function removeDocument($document_id){
       $response =  $this->repo->removedocument($document_id,$this->customerprofession_id);
       if($response['status']=='success'){
           $this->success('Document removed successfully.');
       }else{
           $this->error($response['message']);
       }
    }

    public function saveplacement(){  
        $this->validate([
          'company'=>'required',
          'position'=>'required',
          'startdate'=>'required',
          'supervisorname'=>'required',
          'supervisorphone'=>'required',
          'supervisoremail'=>'required',
          'supervisorposition'=>'required',
          'is_supervisor_registered'=>'required',
        ]);

        if($this->placement_id){
          $this->updateplacement();
        }else{
          $this->createplacement();
        }
        $this->reset(['company','position','startdate','enddate','supervisorname','supervisorphone','supervisoremail','supervisorposition','is_supervisor_registered','regnumber']);
        $this->placementmodal = false;


      }

      public function createplacement(){
        $response = $this->studentrepo->createplacement([
          'customerprofession_id'=>$this->customerprofession_id,
          'company'=>$this->company,
          'position'=>$this->position,
          'startdate'=>$this->startdate,
          'enddate'=>$this->enddate,
          'supervisorname'=>$this->supervisorname,
          'supervisorphone'=>$this->supervisorphone,
          'supervisoremail'=>$this->supervisoremail,
          'supervisorposition'=>$this->supervisorposition,
          'is_supervisor_registered'=>$this->is_supervisor_registered,
          'regnumber'=>$this->regnumber
        ]);
        if($response['status']=='success'){
            $this->placementmodal = false;
            $this->success('Placement created successfully.');
          
        }else{
            $this->error($response['message']);
        }
      }

      public function updateplacement(){
        $response = $this->studentrepo->updateplacement($this->placement_id, [
          'company'=>$this->company,
          'position'=>$this->position,
          'startdate'=>$this->startdate,
          'enddate'=>$this->enddate,
          'supervisorname'=>$this->supervisorname,
          'supervisorphone'=>$this->supervisorphone,
          'supervisoremail'=>$this->supervisoremail,
          'supervisorposition'=>$this->supervisorposition,
          'is_supervisor_registered'=>$this->is_supervisor_registered,
          'regnumber'=>$this->regnumber
        ]);
        if($response['status']=='success'){
            $this->placementmodal = false;
            $this->success('Placement updated successfully.');
          
        }else{
            $this->error($response['message']);
        }
        
      }
      public function editplacement($id){
        $this->placement_id = $id;
        $placement = $this->studentrepo->getplacement($id);
        $this->company = $placement->company;
        $this->position = $placement->position;
        $this->startdate = $placement->startdate;
        $this->enddate = $placement->enddate;
        $this->supervisorname = $placement->supervisorname;
        $this->supervisorphone = $placement->supervisorphone;
        $this->supervisoremail = $placement->supervisoremail;
        $this->supervisorposition = $placement->supervisorposition;
        $this->is_supervisor_registered = $placement->is_supervisor_registered;
        $this->regnumber = $placement->regnumber;
        $this->placementmodal = true;
    }
    public function deleteplacement($id){
        $response = $this->studentrepo->deleteplacement($id);
        if($response['status']=='success'){
            $this->success('Placement deleted successfully.');
        }else{
            $this->error($response['message']);
        }
    } 
    public function generateregistrationinvoice(){
        $response = $this->repo->generateregistrationinvoice($this->customerprofession_id);
    
        if($response['status']=='success'){
            $this->success('Registration invoice generated successfully.');
        }else{
            $this->error($response['message']);
        }
    }  
    
    public function downloadregistrationcertificate($id){
        $registration = $this->repo->generatestudentcertificate($id);

        // Only this student's own approved registration, and only once the registration invoice is paid
        abort_unless($registration && (int) $registration->customerprofession_id === (int) $this->customerprofession_id && $registration->status === 'APPROVED', 403);
        $invoice = \App\Models\Invoice::where('source', 'customerprofession')->where('source_id', $registration->customerprofession_id)
            ->where('description', 'Registration')->orderByDesc('id')->first();
        if (! trim((string) $registration->customerprofession?->registrationnumber)) {
            $this->error('Your registration number has not been issued yet. The council will generate it, then you can download the certificate.');

            return;
        }
        if (! $invoice || $invoice->status !== 'PAID') {
            $this->error('The certificate can be downloaded once the registration invoice is paid.');

            return;
        }
   
        //dd($registration);
        $check = \App\Services\CertificateAccess::download($registration, auth()->user());
        if (! $check['ok']) {
            $this->error($check['message']);
            $this->dispatch('refresh');

            return;
        }

        // Generate QR code as SVG string
        $qrcodeUri = \App\Services\CertificateQr::registration($registration);
        
        // Generate PDF with the QR code as a data URI
        $pdf = Pdf::loadView('certificates.studentregistrations', [
            'qrcode' => $qrcodeUri,
            'data'=>$registration
        ]);
        
        // Return the PDF for download
        return response()->streamDownload(function () use ($pdf) {
            echo $pdf->stream();
        }, "registration_certificate.pdf");
    }


    public function render()
    {
        return view('livewire.admin.customerstudentshow',['data'=>$this->getdata(),'qualificationlevels'=>$this->getqualificationlevels(),'currencies'=>$this->getcurrencies(),
            'institutionoptions'=>$this->getinstitutionoptions(),'qualificationoptions'=>$this->getqualificationoptions()]);
    }
}
