<?php

namespace App\Http\Controllers\Api;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Division;
use App\Models\Hazard_location;
use App\Models\Hazard_Report;
use App\Models\Position;
use App\Models\PositionClass;
use App\Models\Project;
use App\Models\User;
use App\Models\UserProfileView;
use App\Models\WorkSchedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class MasterController extends Controller
{
    public function company()
    {
        try {
            $company = Company::all();
            return ResponseHelper::jsonSuccess('success get data', $company);
        } catch (\Exception $err) {
            return ResponseHelper::jsonError($err->getMessage(), 500);
        }
    }


    public function hazard_location()
    {
        try {
            $company = Hazard_location::all();
            return ResponseHelper::jsonSuccess('success get data', $company);
        } catch (\Exception $err) {
            return ResponseHelper::jsonError($err->getMessage(), 500);
        }
    }

    public function division(String $id)
    {
        try {
            $data = Division::where('company_id', $id)->get();
            return ResponseHelper::jsonSuccess('success get data', $data);
        } catch (\Exception $err) {
            return ResponseHelper::jsonError($err->getMessage(), 500);
        }
    }

    public function project(String $id)
    {
        try {
            $data = Project::where('company_id', $id)->get();
            return ResponseHelper::jsonSuccess('success get data', $data);
        } catch (\Exception $err) {
            return ResponseHelper::jsonError($err->getMessage(), 500);
        }
    }

    public function position(String $id)
    {
        try {
            $data = Position::where('company_id', $id)->get();
            return ResponseHelper::jsonSuccess('success get data', $data);
        } catch (\Exception $err) {
            return ResponseHelper::jsonError($err->getMessage(), 500);
        }
    }

    public function user(String $id)
    {
        try {
            $data = User::with('employee', 'profile')->whereHas('employee', function($employee) use($id){
                $employee->where('company_id', $id);
            })->where('status', 'Y')->get();
            return ResponseHelper::jsonSuccess('success get data', $data);
        } catch (\Exception $err) {
            return ResponseHelper::jsonError($err->getMessage(), 500);
        }
    }

    public function pic(Request $request)
    {
        try {
            $name = $request->name ?? '';
            $user = Auth::guard('api')->user();
            $data = UserProfileView::where('status', 'Y')->where('name', 'LIKE', '%'.$name.'%')->where('company_id', $user->employee->company_id);
            
            if($request->has('limit')){
                $data = $data->limit($request->limit);
            }

            if($request->has('position')){
                $data = $data->where('position', 'LIKE', '%'.$request->position.'%');
            }

            return ResponseHelper::jsonSuccess('success get data', $data->get());
        } catch (\Exception $err) {
            return ResponseHelper::jsonError($err->getMessage(), 500);
        }
    }

    public function request_count()
    {
        try {
            $data = Hazard_Report::where('status', 'open')->count();
            return ResponseHelper::jsonSuccess('success get data', $data);
        } catch (\Exception $err) {
            return ResponseHelper::jsonError($err->getMessage(), 500);
        }
    }

    public function work_schedule()
    {
        try {
            $data = WorkSchedule::with('shift')->get();
            return ResponseHelper::jsonSuccess('success get data', $data);
        } catch (\Exception $err) {
            return ResponseHelper::jsonError($err->getMessage(), 500);
        }
    }

    public function position_class()
    {
        try {
            $data = PositionClass::get();
            return ResponseHelper::jsonSuccess('success get data', $data);
        } catch (\Exception $err) {
            return ResponseHelper::jsonError($err->getMessage(), 500);
        }
    }
}
