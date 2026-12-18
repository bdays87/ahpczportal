<?php

namespace App\implementations;

use App\Interfaces\icustomerapplicationInterface;
use App\Interfaces\igeneralutilsInterface;
use App\Models\Customerapplication;
use App\Models\Mycdp;
use App\Notifications\ApplicationApprovalNotification;
use Illuminate\Support\Facades\Auth;

class _customerapplicationRepository implements icustomerapplicationInterface
{
    /**
     * Create a new class instance.
     */
    protected $customerapplication;

    protected $mycdp;

    protected $generalutils;

    public function __construct(Customerapplication $customerapplication, Mycdp $mycdp, igeneralutilsInterface $generalutils)
    {
        $this->customerapplication = $customerapplication;
        $this->mycdp = $mycdp;
        $this->generalutils = $generalutils;
    }

    public function retrieve($year, $status, $search = null, $applicationtype_id = null)
    {
        return $this->customerapplication
            ->with('customerprofession.customer', 'customerprofession.profession', 'applicationtype','documents.document', 'customerprofession.registertype', 'customerprofession.customertype')
            ->withWhereHas('customerprofession.customer', function ($query) use ($search) {
                if ($search) {
                    return $query->where('name', 'like', '%'.$search.'%')->orWhere('surname', 'like', '%'.$search.'%');
                }
            })
            ->when($applicationtype_id, function ($query) use ($applicationtype_id) {
                return $query->where('applicationtype_id', $applicationtype_id);
            })

            ->where('year', $year)
            ->where('status', $status)
            ->where('applicationtype_id', '!=', 1)
            ->get();
    }

    public function getbyuuid($uuid)
    {
        $customerapplication = $this->customerapplication->with('customerprofession.customer.customeruser.user', 'customerprofession.profession', 'applicationtype', 'documents.document')->where('uuid', $uuid)->first();
        if (! $customerapplication) {
            return ['status' => 'error', 'message' => 'Customer application not found'];
        }
        $yearrange = [$customerapplication->year - 1, $customerapplication->year];
        $mycdps = $this->mycdp->with('attachments')->where('customerprofession_id', $customerapplication->customerprofession_id)->whereIn('year', $yearrange)->get();

        return ['customerapplication' => $customerapplication, 'mycdps' => $mycdps];
    }

    public function makedecision($data)
    {
        $customerapplication = $this->customerapplication->with('customerprofession.customer', 'customerprofession.profession')->find($data['id']);
        if (! $customerapplication) {
            return ['status' => 'error', 'message' => 'Customer application not found'];
        }
        if ($data['status'] == 'APPROVED') {
            // A renewal needs evidence of the minimum CPD points first
            $cpd = \App\Services\CpdRequirement::check($customerapplication->customerprofession_id, $customerapplication->year);
            if (! $cpd['met']) {
                return ['status' => 'error', 'message' => \App\Services\CpdRequirement::message($cpd)];
            }
            $certificatenumber = $this->generalutils->generatecertificatenumber($customerapplication->year, $customerapplication->customerprofession->profession->prefix, $customerapplication->id, 'practising');
            $customerapplication->update(['status' => 'APPROVED', 'approvedby' => Auth::user()->id, 'certificate_number' => $certificatenumber, 'registration_date' => date('Y-m-d'), 'certificate_expiry_date' => date('Y').'-12-31']);
        } elseif ($data['status'] == 'REJECTED') {
            $customerapplication->update(['status' => 'REJECTED', 'approvedby' => Auth::user()->id, 'comment' => $data['comment']]);
        }
        $user = $customerapplication->customerprofession->customer?->customeruser?->user;
        if ($user) {
            $user->notify(new ApplicationApprovalNotification($customerapplication->customerprofession->customer, $customerapplication->customerprofession->profession, $data['status'], $data['comment']));
        }

        return ['status' => 'success', 'message' => 'Customer application decision made successfully'];
    }

    public function resubmit($uuid)
    {
        $customerapplication = $this->customerapplication->where('uuid', $uuid)->first();
        if (! $customerapplication) {
            return ['status' => 'error', 'message' => 'Application not found'];
        }
        if ($customerapplication->status !== 'REJECTED') {
            return ['status' => 'error', 'message' => 'Only rejected applications can be resubmitted'];
        }
        $customerapplication->update(['status' => 'AWAITING', 'approvedby' => null]);

        return ['status' => 'success', 'message' => 'Application resubmitted successfully'];
    }

    public function reportData(array $filters = [])
    {
        $query = $this->customerapplication
            ->with([
                'customerprofession.customer.province',
                'customerprofession.customer.city',
                'customerprofession.profession',
                'customerprofession.registertype',
                'customerprofession.customertype',
                'applicationtype',
            ])
            ->whereHas('customerprofession.customer');

        // Filter by date range
        if (! empty($filters['date_from'])) {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }

        // Filter by province
        if (! empty($filters['province_id'])) {
            $query->whereHas('customerprofession.customer', function ($q) use ($filters) {
                $q->where('province_id', $filters['province_id']);
            });
        }

        // Filter by city
        if (! empty($filters['city_id'])) {
            $query->whereHas('customerprofession.customer', function ($q) use ($filters) {
                $q->where('city_id', $filters['city_id']);
            });
        }

        // Filter by gender
        if (! empty($filters['gender'])) {
            $query->whereHas('customerprofession.customer', function ($q) use ($filters) {
                $q->where('gender', $filters['gender']);
            });
        }

        // Filter by register type
        if (! empty($filters['registertype_id'])) {
            $query->whereHas('customerprofession', function ($q) use ($filters) {
                $q->where('registertype_id', $filters['registertype_id']);
            });
        }

        // Filter by year
        if (! empty($filters['year'])) {
            $query->where('year', $filters['year']);
        }

        // Filter by profession
        if (! empty($filters['profession_id'])) {
            $query->whereHas('customerprofession', function ($q) use ($filters) {
                $q->where('profession_id', $filters['profession_id']);
            });
        }

        // Filter by status
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        // Filter by application type
        if (! empty($filters['applicationtype_id'])) {
            $query->where('applicationtype_id', $filters['applicationtype_id']);
        }

        // Search by name
        if (! empty($filters['search'])) {
            $query->whereHas('customerprofession.customer', function ($q) use ($filters) {
                $q->where('name', 'like', '%'.$filters['search'].'%')
                    ->orWhere('surname', 'like', '%'.$filters['search'].'%')
                    ->orWhere('email', 'like', '%'.$filters['search'].'%');
            });
        }

        return $query->orderBy('created_at', 'desc')->get();
    }

    public function compliancereportData(array $filters = [])
    {
        $year = $filters['year'] ? $filters['year'] : date('Y');
        $query = $this->customerapplication
            ->with([
                'customerprofession.customer.province',
                'customerprofession.customer.city',
                'customerprofession.profession',
                'customerprofession.registertype',
                'customerprofession.customertype',
                'applicationtype',
            ])
            ->whereHas('customerprofession.customer')
            ->where('status', 'APPROVED')
            ->where('certificate_expiry_date', '>', now())
            ->where('year', $year)

            ->when($filters['profession_id'], function ($query) use ($filters) {
                if ($filters['profession_id']) {
                    $query->whereHas('customerprofession', function ($q) use ($filters) {
                        $q->where('profession_id', $filters['profession_id']);
                    });
                }
            })
            ->when($filters['gender'], function ($query) use ($filters) {

                $query->whereHas('customerprofession.customer', function ($q) use ($filters) {
                    $q->where('gender', $filters['gender']);
                });

            })
            ->when($filters['province_id'], function ($query) use ($filters) {
                if ($filters['province_id']) {
                    $query->whereHas('customerprofession.customer', function ($q) use ($filters) {
                        $q->where('province_id', $filters['province_id']);
                    });
                }
            })
            ->when($filters['city_id'], function ($query) use ($filters) {
                if ($filters['city_id']) {
                    $query->whereHas('customerprofession.customer', function ($q) use ($filters) {
                        $q->where('city_id', $filters['city_id']);
                    });
                }
            })
            ->when($filters['registertype_id'] ?? null, function ($query) use ($filters) {
                $query->whereHas('customerprofession', function ($q) use ($filters) {
                    $q->where('registertype_id', $filters['registertype_id']);
                });
            })
            ->when($filters['search'], function ($query) use ($filters) {
                if ($filters['search']) {
                    $term = '%'.$filters['search'].'%';
                    // Name, customer number or the registration number printed on the certificate
                    $query->whereHas('customerprofession', function ($cp) use ($term) {
                        $cp->where('registrationnumber', 'like', $term)
                            ->orWhereHas('customer', function ($q) use ($term) {
                                $q->where('name', 'like', $term)
                                    ->orWhere('surname', 'like', $term)
                                    ->orWhere('email', 'like', $term)
                                    ->orWhere('regnumber', 'like', $term);
                            });
                    });
                }
            })
            // Only certificates the Council has released are on the public list
            ->when(config('certificates.council_release'), fn ($query) => $query->whereNotNull('council_released_at'));

        return $query->orderBy('created_at', 'desc')->whereDate('certificate_expiry_date', '>=', now())->paginate(20);
    }
}
