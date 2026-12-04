<?php

declare(strict_types=1);

return [

    // Reaction types and models (InvalidReactionType, InvalidArgumentException).
    'invalid_key' => 'The reaction type :type is not a valid key: use a lowercase letter followed by up to 63 letters, digits, "_" or "-".',
    'invalid_type' => 'The reaction type :type is neither a registered key nor exactly one emoji.',
    'invalid_utf8' => 'with invalid UTF-8',
    'free_form_not_allowed' => 'The [:group] reaction group does not allow free-form emoji, so :type cannot be used.',
    'not_selectable' => 'The reaction type [:type] is not selectable in the [:group] group.',
    'unsaved_model' => 'The :side [:model] is not saved: save it before it reacts or is reacted to.',
    'no_primary_key' => 'The :side [:model] has no usable primary key.',
    'key_too_long' => 'The key of the :side [:model] is :length characters long; the reactions table stores keys of up to :maximum characters.',
    'morph_type_too_long' => 'The morph type of the :side [:model] is :length characters long; the reactions table stores up to :maximum. Register a shorter alias with Relation::morphMap().',
    'not_in_batch' => 'The reactable [:model] was not in this ReactionView::forMany() batch.',
    'batch_needs_models' => 'ReactionView::forMany() takes Eloquent models; pass a paginator\'s getCollection().',
    'side_reactor' => 'reactor',
    'side_reactable' => 'reactable',

    // Writes (ReactionNotAllowed, RuntimeException).
    'not_allowed' => 'The reaction policy does not allow [:reactor] to react with [:type] to [:reactable].',
    'kept_changing' => 'The reactions of this pair kept changing while they were written, :attempts times in a row. Try again.',
    'save_cancelled' => 'A model event cancelled saving the reaction, so it was not created.',
    'table_exists' => 'The [:table] table already exists, so pharaonic/laravel-reacts cannot create it. Set pharaonic.reacts.table to another name, or move the existing table out of the way.',

    // Definitions (InvalidReactionType, InvalidReactionConfiguration).
    'definition_not_array' => 'The :source definition must be an array, not :value.',
    'definition_unknown_fields' => 'The :source definition has unknown fields (:fields); use :allowed.',
    'definition_label' => 'The :source definition needs a label of 1 to :maximum characters without control characters, not :value.',
    'definition_emoji' => 'The :source definition emoji must be null or exactly one emoji, not :value.',
    'definition_icon' => 'The :source definition icon must be null, a relative path, or an https URL of up to :maximum characters, not :value.',
    'definition_meta' => 'The :source definition meta must be an array with string keys, not :value.',
    'definition_meta_json' => 'The :source definition meta cannot be encoded as JSON: :error',
    'emoji_unsupported' => 'Free-form emoji reactions need PCRE2 10.40 or later for its Unicode emoji properties; this PHP uses PCRE :version.',

    // Configuration (InvalidReactionConfiguration).
    'catalog_not_arrays' => 'The pharaonic.reacts.definitions and pharaonic.reacts.groups settings must be arrays.',
    'definition_key' => 'The pharaonic.reacts.definitions key :key is not a valid type key: a lowercase letter followed by up to 63 letters, digits, "_" or "-".',
    'group_key' => 'The pharaonic.reacts.groups key :key is not a valid type key: a lowercase letter followed by up to 63 letters, digits, "_" or "-".',
    'group_type_key' => 'The :setting.types entry :key is not a valid type key: a lowercase letter followed by up to 63 letters, digits, "_" or "-".',
    'unknown_group' => 'The reaction group :group of [:model] is not configured in pharaonic.reacts.groups.',
    'default_group_missing' => 'The pharaonic.reacts.default_group setting names [:group], which pharaonic.reacts.groups does not configure.',
    'default_group_invalid' => 'The pharaonic.reacts.default_group setting must be a group key, not :value.',
    'group_not_array' => 'The :setting setting must be an array.',
    'group_unknown_fields' => 'The :setting setting has unknown fields (:fields); use :allowed.',
    'group_extends' => 'The :setting.extends setting names no configured group: :value.',
    'group_types' => 'The :setting.types setting must be a list of type keys.',
    'group_undefined_type' => 'The :setting.types setting lists [:type], which pharaonic.reacts.definitions does not define.',
    'group_free_form' => 'The :setting.free_form setting must be true, false, or null.',
    'group_cycle' => 'The pharaonic.reacts.groups inheritance has a cycle: :path.',
    'mode_setting' => 'The pharaonic.reacts.mode setting must be "multiple" or "single", not :value.',
    'mode_method' => ':method must return "multiple" or "single", not :value.',
    'boolean_setting' => 'The pharaonic.reacts.:key setting must be true or false, not :value.',
    'model_setting' => 'The pharaonic.reacts.model setting must name :class or a subclass of it, not :value.',
    'table_setting' => 'The pharaonic.reacts.table setting must be a table name (letters, digits and "_", up to 64), not :value.',
    'connection_setting' => 'The pharaonic.reacts.connection setting must be null or a connection in database.connections, not :value.',
    'policy_setting' => 'The pharaonic.reacts.policy setting must name a class implementing :contract, not :value.',

];
