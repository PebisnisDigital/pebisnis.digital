<?php
declare(strict_types=1);
namespace App\Http;
use App\Support\Business\LegacyMemberRegistry;
use Illuminate\Http\Request;
final class PilotLegacyShadow{
 public function page(Request $r){PilotWeb::requireDemoAdmin($r);return view('business.pilot-legacy-shadow',['shadow'=>(new LegacyMemberRegistry('/pilot-private/legacy-members'))->shadowRuntime()]);}
 public function lookup(Request $r){PilotWeb::requireDemoAdmin($r);$d=$r->validate(['legacy_uid'=>'required|string|regex:/^[1-9][0-9]{0,15}$/D','action'=>'required|in:chat,checkout,access,optin,optout,episode','episode'=>'nullable|integer|min:1|max:365']);return view('business.pilot-legacy-shadow',['shadow'=>(new LegacyMemberRegistry('/pilot-private/legacy-members'))->shadowRuntime($d['legacy_uid'],$d['action'],isset($d['episode'])?(int)$d['episode']:null)]);}
}
