<?php

namespace App\implementations;

use App\Interfaces\iotherapplicationInterface;
use App\Models\Otherapplication;
use App\Models\Otherapplicationdocument;
use App\Models\Otherapplicationinstservice;
use App\Models\Otherapplicationinstcustomer;
use App\Models\Customer;
use Illuminate\Support\Str;
use App\Interfaces\invoiceInterface;
use App\Interfaces\igeneralutilsInterface;
use App\Interfaces\iotherserviceInterface;
use Illuminate\Support\Facades\Auth;
use App\Notifications\OtherapplicationDecisionNotification;

class _otherapplicationRepository implements iotherapplicationInterface
{
    protected $otherapplication;
    protected $otherapplicationdocument;
    protected $otherapplicationinstservice;
    protected $otherapplicationinstcustomer;
    protected $customer;
    protected $otherservice;
    protected $invoicerepo;
    protected $generalutils;

    public function __construct(
        Otherapplication $otherapplication,
        Otherapplicationdocument $otherapplicationdocument,
        Otherapplicationinstservice $otherapplicationinstservice,
        Otherapplicationinstcustomer $otherapplicationinstcustomer,
        Customer $customer,
        invoiceInterface $invoicerepo,
        igeneralutilsInterface $generalutils,
        iotherserviceInterface $otherservice
    ) {
        $this->otherapplication = $otherapplication;
        $this->otherapplicationdocument = $otherapplicationdocument;
        $this->otherapplicationinstservice = $otherapplicationinstservice;
        $this->otherapplicationinstcustomer = $otherapplicationinstcustomer;
        $this->customer = $customer;
        $this->invoicerepo = $invoicerepo;
        $this->generalutils = $generalutils;
        $this->otherservice = $otherservice;
    }

    public  function getbycustomer($customer_id,$year){
        return $this->otherapplication
            ->with('customer', 'otherservice', 'documents', 'approvedby')
            ->where('customer_id', $customer_id)
            ->where('period', '>=', $year)
            ->orderBy('created_at', 'desc')
            ->get();
    }

    public  function getbyid($id){
        return $this->otherapplication
            ->find($id);
    }
    public  function create($data){
        try{
            $check = $this->otherapplication->where('customer_id', $data['customer_id'])->where('otherservice_id', $data['otherservice_id'])->where('period', $data['period'])->first();
            if($check){
                return ["status"=>"error","message"=>"Other application already exists"];
            }
            $data['uuid'] = Str::uuid()->toString();
           $otherapplication = $this->otherapplication->create($data);
           $otherservice = $this->otherservice->get($data['otherservice_id']);
            $invoice_number = $this->generalutils->generateinvoice($otherapplication->id);
            $this->invoicerepo->createotherapplicationinvoice([
                'customer_id' => $data['customer_id'],
                'source_id' => $otherapplication->id,
                'invoice_number' => $invoice_number,
                'uuid' => Str::uuid()->toString(),
                'amount' => $otherservice->amount,
                'currency_id' => $otherservice->currency_id,
                'source' => 'otherapplication',
                'description' => 'Other Application',
                'createdby' => Auth::user()->id,
                'year' => $data['period'],
                'status' => 'PENDING',
            ]);
            return ["status"=>"success","message"=>"Other application created successfully","uuid"=>$data['uuid']];
        }catch(\Exception $e){
            return ["status"=>"error","message"=>$e->getMessage()];
        }

    }
    public function makedecision($uuid,$status,$comment=null){
        try{
        $otherapplication = $this->otherapplication->with('customer', 'otherservice', 'customerprofession.profession')->where('uuid', $uuid)->first();
        if(!$otherapplication){
            return ["status"=>"error","message"=>"Other application not found"];
        }
        if($status == "APPROVED"){
            if($otherapplication->otherservice->requireapproval == "YES"){
                $expirydate = "LIFETIME";
                $certificatenumber ="";
                if($otherapplication->otherservice->expiretype == "ANNUAL"){
                    $expirydate = $otherapplication->period . '-12-31';
                    $certificatenumber = $this->generalutils->generatecertificatenumber($otherapplication->period, $otherapplication->customerprofession->profession->prefix, $otherapplication->id, 'other');

                }
                $registrationdate = date('Y-m-d');
               $otherapplication->update(['status' => $status, 'certificate_number' => $certificatenumber, 'certificate_expiry_date' => $expirydate, 'registration_date' => $registrationdate, 'approvedby' => Auth::user()->id]);
            }
        }else{
            $otherapplication->update(['status' => $status, 'approvedby' => Auth::user()->id, 'comment' => $comment]);
        }
        $user = $otherapplication->customer?->customeruser?->user;
        if($user){
            $user->notify(new OtherapplicationDecisionNotification($otherapplication->customer, $otherapplication->otherservice, $status));
        }
        return ["status"=>"success","message"=>"Other application decision made successfully"];
        }catch(\Exception $e){
            return ["status"=>"error","message"=>$e->getMessage()];
        }
    }
    public function getvalidinstitutions($search = null, $service = null, $province_id = null, $practitioner = null)
    {
        return $this->otherapplication
            ->with('customerprofession.profession', 'customer.province', 'otherservice', 'instservices', 'services.subtests', 'instaccreditations', 'instcustomers.customer.customerprofessions.registertype', 'instcustomers.customer.customerprofessions.applications')
            ->where('status', 'APPROVED')
            ->where('tradename', '!=', null)
            // ->where('period', '>=', date('Y'))
            ->when($search, function ($query) use ($search) {
                return $query->where(function($q) use ($search) {
                    $q->where('tradename', 'like', '%'.$search.'%')
                      ->orWhereHas('customer', function ($q2) use ($search) {
                          $q2->where('name', 'like', '%'.$search.'%')
                             ->orWhere('surname', 'like', '%'.$search.'%');
                      })
                      ->orWhereHas('instcustomers.customer', function ($q3) use ($search) {
                          $q3->where('name', 'like', '%'.$search.'%')
                             ->orWhere('surname', 'like', '%'.$search.'%')
                             ->orWhere('regnumber', 'like', '%'.$search.'%');
                      })
                      // services and tests the institution offers
                      ->orWhereHas('instservices', function ($q4) use ($search) {
                          $this->offeredservices($q4)->where(function ($w) use ($search) {
                              $w->where('name', 'like', '%'.$search.'%')
                                ->orWhere('description', 'like', '%'.$search.'%');
                          });
                      });
                });
            })
            // every institution offering the chosen service (or sub-test)
            ->when($service, function ($query) use ($service) {
                return $query->where(function ($q) use ($service) {
                    $q->where('service', $service)
                      ->orWhereHas('instservices', fn ($s) => $this->offeredservices($s)->where('name', $service));
                });
            })
            ->when($province_id, function ($query) use ($province_id) {
                return $query->whereHas('customer', function ($q) use ($province_id) {
                    $q->where('province_id', $province_id);
                });
            })
            ->when($practitioner, function ($query) use ($practitioner) {
                return $query->whereHas('instcustomers.customer', function ($q) use ($practitioner) {
                    $q->where('name', 'like', '%'.$practitioner.'%')
                      ->orWhere('surname', 'like', '%'.$practitioner.'%')
                      ->orWhere('regnumber', 'like', '%'.$practitioner.'%');
                });
            })
            ->paginate(12);
    }

    /** Services that count as offered: anything not switched off. */
    private function offeredservices($query)
    {
        return $query->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'INACTIVE'));
    }

    /** Every service and sub-test offered by approved institutions, once each, A to Z. */
    public function getserviceoptions()
    {
        $approved = fn () => $this->otherapplication->newQuery()->where('status', 'APPROVED')->whereNotNull('tradename');

        $legacy = $approved()->whereNotNull('service')->distinct()->pluck('service');

        // When no services were captured, the institution's own name was stored as its service: leave those out
        $names = $approved()->with(['instservices' => fn ($q) => $this->offeredservices($q)])->get(['id', 'tradename'])
            ->flatMap(fn ($application) => $application->instservices->pluck('name')
                ->reject(fn ($name) => mb_strtolower(trim($name)) === mb_strtolower(trim($application->tradename))));

        return $legacy->concat($names)->map(fn ($name) => trim((string) $name))->filter()
            ->unique(fn ($name) => mb_strtolower($name))->sort(SORT_NATURAL | SORT_FLAG_CASE)->values();
    }
    public  function update($id, $data){
        try{
            $check = $this->otherapplication->where('customer_id', $data['customer_id'])->where('otherservice_id', $data['otherservice_id'])->where('period', $data['period'])->where('id', '!=', $id)->first();
            if($check){
                return ["status"=>"error","message"=>"Other application already exists"];
            }
            $check = $this->otherapplication->where('id', $id)->first();
            $this->otherapplication->where('id', $id)->update($data);
            return ["status"=>"success","message"=>"Other application updated successfully",'uuid'=>$check->uuid];
        }catch(\Exception $e){
            return ["status"=>"error","message"=>$e->getMessage()];
        }
    }
    public  function delete($id){
        try{
            $this->otherapplication->where('id', $id)->delete();
            return ["status"=>"success","message"=>"Other application deleted successfully"];
        }catch(\Exception $e){
            return ["status"=>"error","message"=>$e->getMessage()];
        }
    }
    public  function getdocuments($id){
        return $this->otherapplicationdocument
            ->with('otherservicedocument', 'document')
            ->where('otherapplication_id', $id)
            ->get();
    }
    public  function createdocument($data){
        try{
            $check = $this->otherapplicationdocument->where('otherapplication_id', $data['otherapplication_id'])->where('otherservicedocument_id', $data['otherservicedocument_id'])->first();
            if($check){
                return ["status"=>"error","message"=>"Document already exists"];
            }
            $this->otherapplicationdocument->create($data);
            return ["status"=>"success","message"=>"Document created successfully"];
        }catch(\Exception $e){
            return ["status"=>"error","message"=>$e->getMessage()];
        }
    }
    public  function deletedocument($id){
        try{
            $this->otherapplicationdocument->where('id', $id)->delete();
            return ["status"=>"success","message"=>"Document deleted successfully"];
        }catch(\Exception $e){
            return ["status"=>"error","message"=>$e->getMessage()];
        }
    }
    public function verifydocument($id,$data){
        try{
            $this->otherapplicationdocument->where('id', $id)->update($data);
            return ["status"=>"success","message"=>"Document verified successfully"];
        }catch(\Exception $e){
            return ["status"=>"error","message"=>$e->getMessage()];
        }
    }

    public function addinstservice($data){
        try{
            $this->otherapplicationinstservice->create($data);
            return ['status'=>'success','message'=>'Service added successfully'];
        }catch(\Exception $e){
            return ['status'=>'error','message'=>$e->getMessage()];
        }
    }

    public function removeinstservice($id){
        try{
            $this->otherapplicationinstservice->findOrFail($id)->delete();
            return ['status'=>'success','message'=>'Service removed successfully'];
        }catch(\Exception $e){
            return ['status'=>'error','message'=>$e->getMessage()];
        }
    }

    public function addinstcustomer($data){
        try{
            $check = $this->otherapplicationinstcustomer
                ->where('otherapplication_id', $data['otherapplication_id'])
                ->where('customer_id', $data['customer_id'])
                ->first();
            if($check){
                return ['status'=>'error','message'=>'Practitioner already added'];
            }
            $this->otherapplicationinstcustomer->create($data);
            return ['status'=>'success','message'=>'Practitioner added successfully'];
        }catch(\Exception $e){
            return ['status'=>'error','message'=>$e->getMessage()];
        }
    }

    public function removeinstcustomer($id){
        try{
            $this->otherapplicationinstcustomer->findOrFail($id)->delete();
            return ['status'=>'success','message'=>'Practitioner removed successfully'];
        }catch(\Exception $e){
            return ['status'=>'error','message'=>$e->getMessage()];
        }
    }

    public function searchcustomers($search){
        return $this->customer
            ->where(function($q) use ($search){
                $q->where('name','like',"%{$search}%")
                  ->orWhere('surname','like',"%{$search}%")
                  ->orWhere('regnumber','like',"%{$search}%");
            })
            ->limit(10)
            ->get();
    }
    public function getbyuuid($uuid){

        $otherapplication = $this->otherapplication->with('customer', 'otherservice', 'documents','customerprofession.profession', 'approvedby', 'invoice', 'instservices', 'services.subtests', 'instaccreditations', 'instcustomers.customer')->where('uuid', $uuid)->first();
        if(!$otherapplication){
            return ["data"=>null,"invoice"=>null];
        }
        $requireddocuments = $this->otherservice->getdocuments($otherapplication->otherservice_id);
        $uploaddocuments = [];
        foreach($requireddocuments->documents as $requireddocument){
            $uploaddocuments[] = [
                'otherservicedocument_id'=>$requireddocuments->id,
                "document_id"=>$requireddocument->document_id,
                "document_name"=>$requireddocument->document->name,
                "id"=>$otherapplication->documents->where("otherservicedocument_id",$requireddocument->id)->first()?->id,
                "upload"=>$otherapplication->documents->where("otherservicedocument_id",$requireddocument->id)->count() > 0,
                "file"=>$otherapplication->documents->where("otherservicedocument_id",$requireddocument->id)->first()?->file
            ];
        }
        return ["data"=>$otherapplication,"uploaddocuments"=>$uploaddocuments,"invoice"=>$otherapplication->invoice];
    }

    public function getotherapplications($search,$status,$year){
        return $this->otherapplication
            ->with('customer', 'otherservice', 'documents', 'approvedby', 'invoice')
            ->where('status', $status)
            ->where('period', '>=', $year)
            ->when($search, function($query) use ($search){
                return $query->whereHas('customer', function($q) use ($search){
                    $q->where('name', 'like', '%'.$search.'%')->orWhere('surname', 'like', '%'.$search.'%');
                });
            })
            ->orderBy('created_at', 'desc')
            ->paginate(10);
    }
}
