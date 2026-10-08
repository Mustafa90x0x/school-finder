<?php

namespace App\Http\Controllers;

use App\Services\OpportunityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * نموذج «اطلب عرضًا توضيحيًا» في موقع EduHub العام.
 *
 * الجواب JSON للنموذج الآلي (Alpine fetch يقرأ response.ok)، وredirect مع
 * واميض للإرسال بلا جافاسكربت. الفعل يُنشأ كفرصة M02 دون مستخدم مسجَّل —
 * المنظمة والفرع المستقبلان من إعداد public_leads داخل الخدمة.
 */
class DemoRequestController extends Controller
{
    public function __construct(private readonly OpportunityService $opportunities) {}

    /**
     * مطابقة التحقق النحوي في src/components/demo-request-form.tsx: الاسم
     * والهاتف إلزاميان، والباقي اختياري، وألا يتجاوز الهاتف 20 رمزًا (عمود الجدول).
     */
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:20', 'regex:/^[+0-9()\-\s]{7,20}$/'],
            'institution' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'source_feature' => ['nullable', 'string', 'max:40'],
            'source_cta' => ['nullable', 'string', 'max:60'],
        ]);

        $opportunity = $this->opportunities->createFromPublicDemo($data);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'reference' => $opportunity->reference], 201);
        }

        return redirect()
            ->back()
            ->with('eduhub_flash', 'استلمنا رسالتك! سيتواصل معك فريقنا خلال يوم عمل واحد لتجهيز العرض المناسب لمؤسستك.');
    }
}
