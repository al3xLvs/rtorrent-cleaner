<?php

declare(strict_types=1);

/*
 * The StyleCI "recommended" preset this project used, translated rule by rule (StyleCI name
 * in a comment when it differs), without trailing_comma_in_multiline_array and
 * phpdoc_var_without_name, which were disabled; plus declare(strict_types=1) in every file.
 */

$finder = (new PhpCsFixer\Finder())
    ->in([__DIR__.'/src', __DIR__.'/tests', __DIR__.'/tools'])
    ->append([__DIR__.'/bin/rtorrent-cleaner', __FILE__]);

return (new PhpCsFixer\Config())
    ->setRiskyAllowed(true)
    // The code targets PHP 8.4 (checked on PHP 8.4 by the CI): lets a newer local PHP run the fixer.
    ->setUnsupportedPhpVersionAllowed(true)
    ->setFinder($finder)
    ->setRules([
        // align_double_arrow, binary_operator_exactly_one_space, unalign_equals
        'binary_operator_spaces' => ['default' => 'single_space', 'operators' => ['=>' => 'align']],
        // blank_line_before_return, blank_line_before_throw, blank_line_before_try
        'blank_line_before_statement' => ['statements' => ['return', 'throw', 'try']],
        // symfony_braces
        'braces_position'                         => true,
        'control_structure_braces'                => true,
        'control_structure_continuation_position' => true,
        'declare_parentheses'                     => true,
        'no_multiple_statements_per_line'         => true,
        'single_space_around_construct'           => true,
        'statement_indentation'                   => true,
        // no_blank_lines_after_attribute, no_extra_consecutive_blank_lines, no_blank_lines_after_throw, no_blank_lines_between_imports
        'no_extra_blank_lines' => ['tokens' => ['attribute', 'extra', 'throw', 'use']],
        // method_visibility_required, property_visibility_required
        'modifier_keywords'                                => ['elements' => ['method', 'property']],
        'array_indentation'                                => true,
        'array_syntax'                                     => ['syntax' => 'short'], // short_array_syntax
        'blank_line_after_namespace'                       => true,
        'blank_line_after_opening_tag'                     => true,
        'blank_line_between_import_groups'                 => true,
        'blank_lines_before_namespace'                     => true, // single_blank_line_before_namespace
        'cast_spaces'                                      => true,
        'class_attributes_separation'                      => ['elements' => ['method' => 'one']], // method_separation
        'class_definition'                                 => true,
        'class_reference_name_casing'                      => true,
        'clean_namespace'                                  => true,
        'compact_nullable_type_declaration'                => true,
        'concat_space'                                     => ['spacing' => 'none'], // concat_without_spaces
        'constant_case'                                    => true, // lowercase_constants
        'declare_equal_normalize'                          => true,
        'elseif'                                           => true,
        'encoding'                                         => true,
        'full_opening_tag'                                 => true,
        'function_declaration'                             => true,
        'general_phpdoc_tag_rename'                        => ['replacements' => ['inheritDocs' => 'inheritDoc']], // phpdoc_singular_inheritdoc
        'heredoc_to_nowdoc'                                => true,
        'include'                                          => true,
        'increment_style'                                  => ['style' => 'post'], // post_increment
        'indentation_type'                                 => true, // indentation
        'integer_literal_case'                             => true,
        'lambda_not_used_import'                           => true, // no_unused_lambda_imports
        'line_ending'                                      => true, // unix_line_endings
        'lowercase_cast'                                   => true,
        'lowercase_keywords'                               => true,
        'lowercase_static_reference'                       => true,
        'magic_constant_casing'                            => true,
        'magic_method_casing'                              => true,
        'method_argument_space'                            => ['on_multiline' => 'ensure_fully_multiline', 'attribute_placement' => 'same_line'], // method_argument_space_strict
        'multiline_whitespace_before_semicolons'           => true, // no_multiline_whitespace_before_semicolons
        'native_function_casing'                           => true,
        'native_type_declaration_casing'                   => true,
        'new_with_parentheses'                             => true,
        'no_alias_language_construct_call'                 => true, // die_to_exit
        'no_alternative_syntax'                            => true,
        'no_binary_string'                                 => true,
        'no_blank_lines_after_class_opening'               => true,
        'no_blank_lines_after_phpdoc'                      => true,
        'no_closing_tag'                                   => true,
        'no_empty_phpdoc'                                  => true,
        'no_empty_statement'                               => true,
        'no_leading_import_slash'                          => true,
        'no_leading_namespace_whitespace'                  => true,
        'no_mixed_echo_print'                              => true, // print_to_echo
        'no_multiline_whitespace_around_double_arrow'      => true,
        'no_short_bool_cast'                               => true,
        'no_singleline_whitespace_before_semicolons'       => true,
        'no_space_around_double_colon'                     => true,
        'no_spaces_after_function_name'                    => true,
        'no_spaces_around_offset'                          => true, // no_spaces_inside_offset, no_spaces_outside_offset
        'no_trailing_comma_in_singleline'                  => true, // no_trailing_comma_in_singleline_*
        'no_trailing_whitespace'                           => true,
        'no_trailing_whitespace_in_comment'                => true,
        'no_unneeded_braces'                               => true,
        'no_unneeded_control_parentheses'                  => true,
        'no_unneeded_import_alias'                         => true,
        'no_unset_cast'                                    => true,
        'no_unused_imports'                                => true,
        'no_useless_return'                                => true,
        'no_whitespace_before_comma_in_array'              => true,
        'no_whitespace_in_blank_line'                      => true,
        'normalize_index_brace'                            => true,
        'nullable_type_declaration'                        => true, // normalize_nullable_type_declaration
        'nullable_type_declaration_for_default_null_value' => true, // nullable_type_declarations
        'object_operator_without_whitespace'               => true,
        'ordered_imports'                                  => ['sort_algorithm' => 'alpha'], // alpha_ordered_imports
        'phpdoc_align'                                     => true, // align_phpdoc
        'phpdoc_indent'                                    => true,
        'phpdoc_inline_tag_normalizer'                     => true,
        'phpdoc_no_access'                                 => true,
        'phpdoc_no_alias_tag'                              => ['replacements' => ['type' => 'var']], // phpdoc_type_to_var
        'phpdoc_no_package'                                => true,
        'phpdoc_no_useless_inheritdoc'                     => true,
        'phpdoc_order'                                     => true,
        'phpdoc_return_self_reference'                     => true,
        'phpdoc_scalar'                                    => true,
        'phpdoc_separation'                                => true,
        'phpdoc_single_line_var_spacing'                   => true,
        'phpdoc_summary'                                   => true,
        'phpdoc_trim'                                      => true,
        'phpdoc_types'                                     => true,
        'return_type_declaration'                          => true,
        'short_scalar_cast'                                => true,
        'single_blank_line_at_eof'                         => true,
        'single_class_element_per_statement'               => true,
        'single_import_per_statement'                      => ['group_to_single_imports' => false], // psr12_single_import_per_statement
        'single_line_after_imports'                        => true,
        'single_line_comment_style'                        => ['comment_types' => ['hash']], // hash_to_slash_comment
        'single_quote'                                     => true,
        'single_trait_insert_per_statement'                => true,
        'space_after_semicolon'                            => true,
        'spaces_inside_parentheses'                        => true, // no_spaces_inside_parenthesis
        'standardize_not_equals'                           => true,
        'switch_case_semicolon_to_colon'                   => true,
        'switch_case_space'                                => true,
        'switch_continue_to_break'                         => true,
        'ternary_operator_spaces'                          => true,
        'trim_array_spaces'                                => true,
        'type_declaration_spaces'                          => true, // function_typehint_space
        'types_spaces'                                     => true, // union_type_without_spaces
        'unary_operator_spaces'                            => true,
        'whitespace_after_comma_in_array'                  => true,
        // Not in the StyleCI preset: strict types everywhere since the move to PHP 8.4.
        'declare_strict_types' => true
    ]);
