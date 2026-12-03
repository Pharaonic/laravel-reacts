<?php

declare(strict_types=1);

return [

    // أنواع التفاعل والنماذج (InvalidReactionType و InvalidArgumentException).
    'invalid_key' => 'نوع التفاعل :type ليس مفتاحًا صالحًا: استخدم حرفًا إنجليزيًا صغيرًا يليه حتى 63 حرفًا أو رقمًا أو "_" أو "-".',
    'invalid_type' => 'نوع التفاعل :type ليس مفتاحًا مسجلًا ولا رمزًا تعبيريًا واحدًا بالضبط.',
    'invalid_utf8' => 'بترميز UTF-8 غير صالح',
    'free_form_not_allowed' => 'مجموعة التفاعلات [:group] لا تسمح بالرموز التعبيرية الحرة، لذا لا يمكن استخدام :type.',
    'not_selectable' => 'نوع التفاعل [:type] غير متاح للاختيار في المجموعة [:group].',
    'unsaved_model' => 'النموذج :side [:model] غير محفوظ: احفظه قبل أن يتفاعل أو يُتفاعل معه.',
    'no_primary_key' => 'النموذج :side [:model] ليس له مفتاح أساسي صالح للاستخدام.',
    'key_too_long' => 'طول مفتاح النموذج :side [:model] هو :length حرفًا؛ يخزن جدول التفاعلات مفاتيح حتى :maximum حرفًا.',
    'morph_type_too_long' => 'طول نوع الربط المتعدد للنموذج :side [:model] هو :length حرفًا؛ يخزن جدول التفاعلات حتى :maximum. سجّل اسمًا مستعارًا أقصر باستخدام Relation::morphMap().',
    'not_in_batch' => 'النموذج [:model] لم يكن ضمن دفعة ReactionView::forMany() هذه.',
    'batch_needs_models' => 'تقبل ReactionView::forMany() نماذج Eloquent فقط؛ مرّر getCollection() الخاصة بالترقيم.',
    'side_reactor' => 'المتفاعل',
    'side_reactable' => 'المُتفاعَل معه',

    // الكتابة (ReactionNotAllowed و RuntimeException).
    'not_allowed' => 'سياسة التفاعلات لا تسمح لـ [:reactor] بالتفاعل بـ [:type] مع [:reactable].',
    'kept_changing' => 'استمرت تفاعلات هذا الزوج في التغير أثناء كتابتها، :attempts مرات متتالية. حاول مرة أخرى.',
    'save_cancelled' => 'ألغى حدث في النموذج حفظ التفاعل، لذا لم يُنشأ.',
    'table_exists' => 'الجدول [:table] موجود بالفعل، لذا لا تستطيع pharaonic/laravel-reacts إنشاءه. اضبط pharaonic.reacts.table على اسم آخر، أو انقل الجدول الموجود.',

    // التعريفات (InvalidReactionType و InvalidReactionConfiguration).
    'definition_not_array' => 'يجب أن يكون التعريف :source مصفوفة، وليس :value.',
    'definition_unknown_fields' => 'يحتوي التعريف :source على حقول غير معروفة (:fields)؛ استخدم :allowed.',
    'definition_label' => 'يحتاج التعريف :source إلى تسمية (label) من 1 إلى :maximum حرفًا دون أحرف تحكم، وليس :value.',
    'definition_emoji' => 'يجب أن يكون الرمز التعبيري (emoji) في التعريف :source فارغًا (null) أو رمزًا تعبيريًا واحدًا بالضبط، وليس :value.',
    'definition_icon' => 'يجب أن تكون أيقونة (icon) التعريف :source فارغة (null) أو مسارًا نسبيًا أو رابط https حتى :maximum حرفًا، وليس :value.',
    'definition_meta' => 'يجب أن تكون بيانات meta في التعريف :source مصفوفة بمفاتيح نصية، وليس :value.',
    'definition_meta_json' => 'لا يمكن ترميز بيانات meta في التعريف :source بصيغة JSON: :error',
    'emoji_unsupported' => 'تحتاج التفاعلات بالرموز التعبيرية الحرة إلى PCRE2 10.40 أو أحدث لخصائص الرموز التعبيرية في Unicode؛ يستخدم PHP هذا الإصدار PCRE :version.',

    // الإعدادات (InvalidReactionConfiguration).
    'catalog_not_arrays' => 'يجب أن يكون الإعدادان pharaonic.reacts.definitions و pharaonic.reacts.groups مصفوفتين.',
    'definition_key' => 'مفتاح pharaonic.reacts.definitions :key ليس مفتاح نوع صالحًا: حرف إنجليزي صغير يليه حتى 63 حرفًا أو رقمًا أو "_" أو "-".',
    'group_key' => 'مفتاح pharaonic.reacts.groups :key ليس مفتاح نوع صالحًا: حرف إنجليزي صغير يليه حتى 63 حرفًا أو رقمًا أو "_" أو "-".',
    'group_type_key' => 'العنصر :key في :setting.types ليس مفتاح نوع صالحًا: حرف إنجليزي صغير يليه حتى 63 حرفًا أو رقمًا أو "_" أو "-".',
    'unknown_group' => 'مجموعة التفاعلات :group الخاصة بـ [:model] غير مضبوطة في pharaonic.reacts.groups.',
    'default_group_missing' => 'يشير الإعداد pharaonic.reacts.default_group إلى [:group]، وهي غير مضبوطة في pharaonic.reacts.groups.',
    'default_group_invalid' => 'يجب أن يكون الإعداد pharaonic.reacts.default_group مفتاح مجموعة، وليس :value.',
    'group_not_array' => 'يجب أن يكون الإعداد :setting مصفوفة.',
    'group_unknown_fields' => 'يحتوي الإعداد :setting على حقول غير معروفة (:fields)؛ استخدم :allowed.',
    'group_extends' => 'يشير الإعداد :setting.extends إلى مجموعة غير مضبوطة: :value.',
    'group_types' => 'يجب أن يكون الإعداد :setting.types قائمة بمفاتيح الأنواع.',
    'group_undefined_type' => 'يذكر الإعداد :setting.types النوع [:type]، وهو غير معرّف في pharaonic.reacts.definitions.',
    'group_free_form' => 'يجب أن تكون قيمة الإعداد :setting.free_form صحيحة (true) أو خاطئة (false) أو فارغة (null).',
    'group_cycle' => 'وراثة pharaonic.reacts.groups تحتوي على حلقة: :path.',
    'mode_setting' => 'يجب أن تكون قيمة الإعداد pharaonic.reacts.mode هي "multiple" أو "single"، وليس :value.',
    'mode_method' => 'يجب أن تعيد :method القيمة "multiple" أو "single"، وليس :value.',
    'boolean_setting' => 'يجب أن تكون قيمة الإعداد pharaonic.reacts.:key صحيحة (true) أو خاطئة (false)، وليس :value.',
    'model_setting' => 'يجب أن يحدد الإعداد pharaonic.reacts.model الصنف :class أو صنفًا فرعيًا منه، وليس :value.',
    'table_setting' => 'يجب أن يكون الإعداد pharaonic.reacts.table اسم جدول (أحرف وأرقام و"_"، حتى 64)، وليس :value.',
    'connection_setting' => 'يجب أن يكون الإعداد pharaonic.reacts.connection فارغًا (null) أو اتصالًا موجودًا في database.connections، وليس :value.',
    'policy_setting' => 'يجب أن يحدد الإعداد pharaonic.reacts.policy صنفًا يطبّق :contract، وليس :value.',

];
