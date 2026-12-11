import 'package:flutter/material.dart';

import '../core/theme.dart';
import '../core/widgets.dart';
import '../main.dart';

/// Bagan struktur organisasi: siapa atasan siapa (bisa disaring per departemen) dan susunan departemen.
/// Datanya diambil langsung dari Data Karyawan, jadi selalu terbaru.
class OrgChartScreen extends StatefulWidget {
  const OrgChartScreen({super.key});

  @override
  State<OrgChartScreen> createState() => _OrgChartScreenState();
}

class _OrgChartScreenState extends State<OrgChartScreen> {
  Map<String, dynamic>? _data;
  Object? _error;
  int? _departmentId;
  bool _loading = true;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_data == null && _error == null) {
      _load();
    }
  }

  Future<void> _load() async {
    setState(() => _loading = true);
    try {
      final response = await SessionScope.of(context).api.get('org-chart', query: {
        if (_departmentId != null) 'department_id': '$_departmentId',
      });
      if (mounted) {
        setState(() {
          _data = Map<String, dynamic>.from(response as Map);
          _error = null;
        });
      }
    } on Object catch (error) {
      if (mounted) {
        setState(() => _error = error);
      }
    } finally {
      if (mounted) {
        setState(() => _loading = false);
      }
    }
  }

  List<Map<String, dynamic>> _flatDepartments(List<dynamic> nodes, [int depth = 0]) => [
        for (final node in nodes.cast<Map<String, dynamic>>()) ...[
          {'id': node['id'], 'name': '${'  ' * depth}${node['name']}'},
          ..._flatDepartments(node['children'] as List<dynamic>, depth + 1),
        ],
      ];

  @override
  Widget build(BuildContext context) {
    final data = _data;

    return DefaultTabController(
      length: 2,
      child: Scaffold(
        appBar: AppBar(
          title: const Text('Struktur Organisasi'),
          bottom: const TabBar(tabs: [Tab(text: 'Per orang'), Tab(text: 'Per departemen')]),
        ),
        body: data == null
            ? Center(
                child: _loading
                    ? const CircularProgressIndicator()
                    : Padding(
                        padding: const EdgeInsets.all(24),
                        child: Column(mainAxisSize: MainAxisSize.min, children: [
                          Text(_error == null ? 'Belum ada data.' : 'Gagal memuat bagan. $_error', textAlign: TextAlign.center),
                          const SizedBox(height: 12),
                          OutlinedButton(onPressed: _load, child: const Text('Coba lagi')),
                        ]),
                      ),
              )
            : TabBarView(children: [
                RefreshIndicator(
                  onRefresh: _load,
                  child: ListView(padding: const EdgeInsets.fromLTRB(12, 12, 12, 32), children: [
                    DropdownButtonFormField<int?>(
                      initialValue: _departmentId,
                      isExpanded: true,
                      decoration: const InputDecoration(labelText: 'Departemen'),
                      items: [
                        const DropdownMenuItem<int?>(value: null, child: Text('Semua departemen')),
                        for (final department in _flatDepartments(data['departments'] as List<dynamic>))
                          DropdownMenuItem<int?>(value: department['id'] as int, child: Text('${department['name']}', overflow: TextOverflow.ellipsis)),
                      ],
                      onChanged: (value) {
                        _departmentId = value;
                        _load();
                      },
                    ),
                    Padding(
                      padding: const EdgeInsets.symmetric(vertical: 8),
                      child: Text('${data['total']} karyawan aktif. Ketuk untuk membuka bawahan.', style: const TextStyle(color: AppTheme.muted)),
                    ),
                    for (final node in (data['data'] as List<dynamic>).cast<Map<String, dynamic>>()) _PersonNode(node: node, depth: 0),
                  ]),
                ),
                RefreshIndicator(
                  onRefresh: _load,
                  child: ListView(padding: const EdgeInsets.fromLTRB(12, 12, 12, 32), children: [
                    for (final node in (data['departments'] as List<dynamic>).cast<Map<String, dynamic>>()) _DepartmentNode(node: node, depth: 0),
                  ]),
                ),
              ]),
      ),
    );
  }
}

class _Avatar extends StatelessWidget {
  const _Avatar(this.text, {this.dark = false});

  final String text;
  final bool dark;

  @override
  Widget build(BuildContext context) => CircleAvatar(
        radius: 18,
        backgroundColor: dark ? AppTheme.ink : AppTheme.gold.withValues(alpha: .35),
        child: Text(text, style: TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: dark ? Colors.white : AppTheme.ink)),
      );
}

class _PersonNode extends StatelessWidget {
  const _PersonNode({required this.node, required this.depth});

  final Map<String, dynamic> node;
  final int depth;

  @override
  Widget build(BuildContext context) {
    final children = (node['children'] as List<dynamic>).cast<Map<String, dynamic>>();
    final subtitle = [node['position'], node['department']].where((value) => value != null).join(' · ');
    final leading = _Avatar('${node['initials']}');

    if (children.isEmpty) {
      return Padding(
        padding: EdgeInsets.only(left: depth * 14.0),
        child: ListTile(dense: true, leading: leading, title: Text('${node['name']}'), subtitle: Text(subtitle)),
      );
    }

    return Padding(
      padding: EdgeInsets.only(left: depth * 14.0),
      child: ExpansionTile(
        initiallyExpanded: depth < 1,
        dense: true,
        shape: const Border(),
        leading: leading,
        title: Text('${node['name']}', style: const TextStyle(fontWeight: FontWeight.w600)),
        subtitle: Text(subtitle),
        trailing: StatusChip('info', '${node['team_size']}'),
        children: [for (final child in children) _PersonNode(node: child, depth: depth + 1)],
      ),
    );
  }
}

class _DepartmentNode extends StatelessWidget {
  const _DepartmentNode({required this.node, required this.depth});

  final Map<String, dynamic> node;
  final int depth;

  @override
  Widget build(BuildContext context) {
    final children = (node['children'] as List<dynamic>).cast<Map<String, dynamic>>();
    final head = node['head'] as Map<String, dynamic>?;
    final subtitle = head == null ? 'Belum ada karyawan' : '${head['name']} · ${head['position'] ?? '-'}';
    final code = (node['code'] as String?) ?? '';
    final leading = _Avatar(code.isNotEmpty ? code : '${node['name']}'.substring(0, 2).toUpperCase(), dark: true);
    final title = Text('${node['name']}', style: const TextStyle(fontWeight: FontWeight.w600));
    final count = StatusChip('info', '${node['total']}');

    return Padding(
      padding: EdgeInsets.only(left: depth * 14.0),
      child: children.isEmpty
          ? ListTile(dense: true, leading: leading, title: title, subtitle: Text(subtitle), trailing: count)
          : ExpansionTile(
              dense: true,
              shape: const Border(),
              leading: leading,
              title: title,
              subtitle: Text(subtitle),
              trailing: count,
              children: [for (final child in children) _DepartmentNode(node: child, depth: depth + 1)],
            ),
    );
  }
}
