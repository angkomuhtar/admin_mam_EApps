<?php

namespace App\Http\Controllers\Api;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\Employee;
use App\Models\User;
use App\Models\Version;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;

class AuthController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __construct()
    {
        $this->middleware('api', ['except' => ['login','register']]);
    }

    public function login(Request $request){
        $validator = Validator::make($request->all(), [
            'email'     => 'required|string',
            'password'  => 'required|min:6',
            'phone_id'  => $request->has('apps') ? 'nullable' : 'required'
        ]);
        if ($validator->fails()) {
            return ResponseHelper::jsonError($validator->errors(), 422);
        }
        $field = filter_var($request->email, FILTER_VALIDATE_EMAIL) ? 'email' : 'username';
        $credentials =[
            $field =>$request->email,
            'password' =>$request->password
        ];

        $token = Auth::guard('api')->attempt($credentials);
        if (!$token) {
            return ResponseHelper::jsonError('password not match', 401);
        }else{
            $user = Auth::guard('api')->user()->load(['employee', 'non_employee', 'profile', 'employee.division', 'employee.position', 'employee.position.position_class', 'signature']);

            if ($user->status != 'Y') {
                return ResponseHelper::jsonError('Maaf, akun telah di nonaktifkan', 401);
            }

            $isAllowedDevice = $user->phone_id == null
                || hash_equals((string) $user->phone_id, (string) $request->phone_id)
                || $user->user_roles == 'superadmin'
                || $request->has('apps');

            if (!$isAllowedDevice) {
                Auth::guard('api')->logout();
                return ResponseHelper::jsonError('maaf, akun telah terintegrasi dengan device lain', 401);
            }

            // if (!$request->has('apps')) {
                // $p2hResponse = Http::timeout(10)->withHeaders([
                //     'Content-Type' => 'application/json',
                //     'Accept' => 'application/json',
                // ])->post(
                //     'https://p2h.mitraabadimahakam.id/api/v1/sso-login',
                //     [
                //         'email' => $credentials[$field],
                //         'password' => $credentials['password'],
                //     ]
                // );

                // if ($p2hResponse->failed()) {
            //         \Log::error('P2H SSO login failed', [
            //             'status' => $p2hResponse->status(),
            //             'body' => $p2hResponse->body(),
            //             'email' => $credentials[$field],
            //         ]);
            //     }
            // }

            if ($user->user_roles != 'superadmin' && !$request->has('apps')) {
                $db = User::find($user->id);
                $db->phone_id = $request->phone_id;
                $db->save();
            }

            return response()->json([
                'status' => 'success',
                'user' => $user,
                'authorisation' => [
                    'token' => $token,
                    'type' => 'bearer',
                ]
            ])->withCookie(cookie('jwt', $token, 60));
        }
    }

    public function register(Request $request){

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => 'required|string|max:255|unique:users',
            'password' => 'required|string|min:6',
        ]);
        if ($validator->fails()) {
            return response()->json($validator->errors(), 422);
        }

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
        ]);

        $token = Auth::guard('api')->login($user);
        return response()->json([
            'status' => 'success',
            'message' => 'User created successfully',
            'user' => $user,
            'authorisation' => [
                'token' => $token,
                'type' => 'bearer',
            ]
        ]);
    }

    public function logout()
    {
        Auth::guard('api')->logout();
        return response()->json([
            'status' => 'success',
            'message' => 'Successfully logged out',
        ]);
    }

    public function refresh()
    {
        try {
            $jwt = JWTAuth::parseToken();
            $payload = $jwt->manager()->setRefreshFlow()->decode($jwt->getToken());
            $owner = User::find($payload->get('sub'));
            if (!$owner || !$owner->tokenVersionMatches($payload->get('tv'))) {
                return response()->json(['error' => 'Token has been revoked'], 401);
            }

            // Refresh the token
            $newToken = $jwt->refresh();

            // Get the authenticated user
            $user = JWTAuth::setToken($newToken)->toUser();

            return response()->json([
                "authorisation" => [
                    'token' => $newToken,
                    'token_type' => 'bearer',
                    'expires_in' => config('jwt.ttl') * 60, // Token expiration in seconds
                ],
                'user' => $user, // Return user data
                'status' => "success"
            ]);
        } catch (\Tymon\JWTAuth\Exceptions\TokenExpiredException $e) {
            return response()->json(['error' => 'Token has expired and cannot be refreshed'], 401);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Could not refresh token'], 401);
        }
    }

    public function me()
    {
        $user = Auth::guard('api')->user()->load(['signature','leaves', 'non_employee', 'employee','profile','profile.religions','profile.marriages','profile.educations', 'employee.division', 'employee.position', 'employee.position.position_class', 'employee.company', 'employee.project']);
        return response()->json([
            'status' => 'success',
            'user' => new UserResource($user)
        ]);
    }

    public function team()
    {
        // $data =  Employee::with('profile', 'division', 'position')->where('division_id', Auth::guard('api')->user()->employee->division_id)
        //     ->where('id', '<>',Auth::guard('api')->user()->employee->id)->get();

        $data = Employee::with('profile', 'division', 'position')
            ->where('division_id', Auth::guard('api')->user()->employee->division_id)
            ->where('id', '<>',Auth::guard('api')->user()->employee->id)->get()
            ->map(function (Employee $emp) {
                    $emp->name = $emp->profile->name;
                    $emp->pos = $emp->position->position;
                    return $emp;
                });
        return response()->json([
            'status' => 'success',
            'data' => $data
        ]);
    }

    public function version(Request $request){

        $validator = Validator::make($request->all(), [
            'device' => 'required'
        ],[
            'device.required' => 'Device Tidak terdeteksi'
        ]);

        if ($validator->fails()) {
            return response()->json($validator->errors(), 422);
        }

        $data = Version::where('device', $request->device)->first();
        return response()->json([
            'status' => 'success',
            'data' => $data
        ]);
    }

    public function change_password(Request $request)
    {
        try {

            $validator = Validator::make($request->all(), [
                'password'     => 'required',
                'new_password'  => 'required|min:6'
            ],[
                'password.required' => 'password tidak boleh kosong',
                'new_password.required' => 'password baru tidak boleh kosong',
                'new_password.min' => 'password baru minimal :min karakter',
            ]);
            if ($validator->fails()) {
                return ResponseHelper::jsonError($validator->errors(), 422);
            }

            $user = User::find(Auth::user()->id);
            $user->makeVisible('password');

            if (Hash::check($request->password, $user->password)) {
                $update = $user->update(['password' => bcrypt($request->new_password)]);
                if ($update) {
                    return ResponseHelper::jsonSuccess('Berhasil Absen Pulang');
                }else{
                    return ResponseHelper::jsonError('error on update', 400);
                }
            };
            return ResponseHelper::jsonError(['password'=>['passsword not match']], 422);

        } catch (\Exception $err) {
            return ResponseHelper::jsonError($err->getMessage(), 500);

        }
    }

    public function change_avatar(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'file' => 'required|image|mimes:jpeg,png,jpg|max:5120', // Example validation rules (file is required, max 10MB)
            ],[
                'file.required' => 'file required',
                'file.image' => 'hanya mendukung file image',
                'file.max' => 'ukuran file maksimum 5 MB',
                'file.mimes' => 'hanya mendukung file jpeg, png, jpg'
            ]);
            if ($validator->fails()) {
                return ResponseHelper::jsonError($validator->errors(), 422);
            }

            if ($request->hasFile('file')) {

                $directory = 'images/avatar/';
                $prefix = Auth::user()->username.'-avatar';
                $files = Storage::disk('public')->files($directory);
                foreach ($files as $d) {
                    $filename = pathinfo($d, PATHINFO_FILENAME);
                    if (str_starts_with($filename, $prefix)) {
                        Storage::disk('public')->delete($d);
                    }
                }
                $file = $request->file('file');
                $fileName = Auth::user()->username.'-avatar'.now()->format('His').'.'.$file->getClientOriginalExtension();
                $fileFullPath = 'images/avatar/'.$fileName;
                Storage::disk('public')->put($fileFullPath, file_get_contents($file));

                $user = User::find(Auth::user()->id)->update(['avatar' => $fileName]);
                return ResponseHelper::jsonSuccess('update berhasil');

            } else {
                return ResponseHelper::jsonError('error on update', 400);
            }
        } catch (\Exception $err) {
            return ResponseHelper::jsonError($err->getMessage(), 500);

        }
    }


}
